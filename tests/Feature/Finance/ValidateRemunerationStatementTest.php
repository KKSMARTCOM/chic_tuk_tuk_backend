<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Actions\BuildStatementFigures;
use App\Domains\Finance\Application\Actions\CancelPayment;
use App\Domains\Finance\Application\Actions\UpdateRemunerationStatement;
use App\Domains\Finance\Application\Actions\ValidateRemunerationStatement;
use App\Domains\Finance\Application\Data\UpdateRemunerationStatementData;
use App\Domains\Finance\Application\Jobs\IssueRemunerationStatement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ValidateRemunerationStatementTest extends TestCase
{
    use RefreshDatabase;

    private VehicleContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-02 09:00:00');
        config(['remuneration.first_month' => '2026-10']);
        Queue::fake();
        // Sans montant journalier, un mois sans paiement n'a pas d'écart : les tests qui ne
        // portent pas sur l'argent valident sans le payer (2026-10-22).
        $this->contract = VehicleContract::factory()->create(['start_date' => '2026-10-01', 'daily_amount' => 0, 'daily_tax' => 0]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function draft(string $month = '2026-10-01'): RemunerationStatement
    {
        return RemunerationStatement::factory()->for($this->contract, 'contract')->create(['month' => $month]);
    }

    private function validate(RemunerationStatement $statement): RemunerationStatement
    {
        return app(ValidateRemunerationStatement::class)($statement, User::factory()->create());
    }

    private function update(RemunerationStatement $statement, array $values): RemunerationStatement
    {
        return app(UpdateRemunerationStatement::class)($statement, UpdateRemunerationStatementData::from($values));
    }

    /** Le code métier d'une ApiException levée par `$call`. */
    private function refusalCode(callable $call): ?string
    {
        try {
            $call();
        } catch (ApiException $e) {
            return $e->errorCode;
        }

        return null;
    }

    /** Un seul jour comptabilisé en octobre, payé `$amount` : le reste du mois immobilisé. */
    private function oneDayEarning(float $amount): Payment
    {
        $this->contract->update(['daily_amount' => $amount, 'daily_tax' => 0]);
        VehiclePause::factory()->forContract($this->contract)->create(['start_date' => '2026-10-02', 'end_date' => '2026-10-31', 'reason_type' => 'agent_change']);

        return Payment::factory()->onDay('2026-10-01')->create(['vehicle_contract_id' => $this->contract->id, 'net_amount' => $amount]);
    }

    public function test_validation_freezes_numbers_and_attaches_payments(): void
    {
        $payment = $this->oneDayEarning(100_000);

        $statement = $this->validate($this->draft());

        $this->assertSame('validated', $statement->status);
        $this->assertSame('FR-2026-10-001', $statement->number);
        $this->assertEquals(100_000, $statement->figures['revenue']);
        $this->assertEquals(100_000 - 27_500, $statement->balance_due);
        $this->assertSame($statement->id, $payment->fresh()->remuneration_statement_id);
        Queue::assertPushed(IssueRemunerationStatement::class);
    }

    public function test_numbers_follow_each_other_within_a_month(): void
    {
        $this->validate($this->draft());
        $other = RemunerationStatement::factory()
            ->for(VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-10-01']), 'contract')
            ->create(['month' => '2026-10-01']);

        $this->assertSame('FR-2026-10-002', $this->validate($other)->number);
    }

    public function test_the_previous_month_must_be_validated_first(): void
    {
        $this->draft('2026-10-01');
        $november = $this->draft('2026-11-01');

        $this->assertSame('STATEMENT_PREVIOUS_NOT_VALIDATED', $this->refusalCode(fn () => $this->validate($november)));
    }

    /** La fiche ne porte plus ni cachet ni signature (2026-10-05) : rien à attendre du serveur. */
    public function test_validation_needs_no_stamp_nor_signature(): void
    {
        $this->assertSame('validated', $this->validate($this->draft())->status);
    }

    public function test_a_validated_statement_cannot_be_edited(): void
    {
        $statement = $this->validate($this->draft());

        $this->assertSame('STATEMENT_NOT_DRAFT', $this->refusalCode(fn () => $this->update($statement, ['note' => 'x'])));
    }

    public function test_lines_may_be_split_freely_within_the_total_outstanding(): void
    {
        $this->oneDayEarning(100_000);

        $statement = $this->update($this->draft(), ['deducted_internet' => 15_000, 'deducted_spotify' => 2_500, 'deducted_manager' => 10_000]);

        $this->assertEquals(15_000, $statement->fresh()->deducted_internet);
    }

    // La réparation du tricycle (2026-11-09).
    public function test_a_withholding_above_the_outstanding_is_refused_on_its_field(): void
    {
        $this->oneDayEarning(100_000);

        try {
            $this->update($this->draft(), ['repair_opened' => 30_000, 'repair_deducted' => 40_000]);
            $this->fail('La retenue au-delà du reste devait être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(['La retenue dépasse le reste à rembourser (30 000 F).'], $e->errors()['repair_deducted']);
        }
    }

    public function test_a_withholding_above_the_month_revenue_is_refused(): void
    {
        $this->oneDayEarning(100_000);

        try {
            $this->update($this->draft(), ['repair_opened' => 200_000, 'repair_deducted' => 150_000]);
            $this->fail('La retenue au-delà des recettes devait être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(['La retenue dépasse le total recettes du mois.'], $e->errors()['repair_deducted']);
        }
    }

    // Une retenue au-delà des recettes ne fait pas aussi parler les charges.
    public function test_a_withholding_above_the_revenue_reports_only_the_repair(): void
    {
        $this->oneDayEarning(100_000);

        try {
            $this->update($this->draft(), ['repair_opened' => 200_000, 'repair_deducted' => 150_000, 'deducted_internet' => 5_000]);
            $this->fail('La retenue au-delà des recettes devait être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(['repair_deducted'], array_keys($e->errors()));
        }
    }

    public function test_validation_freezes_the_repair(): void
    {
        $this->oneDayEarning(100_000);
        $draft = $this->update($this->draft(), ['repair_opened' => 30_000]);
        $this->assertNull($draft->repair_deducted);

        $statement = $this->validate($draft);

        $this->assertEquals(30_000, $statement->repair_deducted);
        $this->assertEquals(30_000, $statement->figures['repair_deducted']);
        $this->assertEquals(0, $statement->figures['repair_remaining']);
        $this->assertEquals(100_000 - 30_000 - 27_500, $statement->balance_due);
    }

    public function test_the_blockers_announce_a_withholding_above_the_outstanding(): void
    {
        $this->oneDayEarning(100_000);
        $draft = $this->draft();
        $draft->update(['repair_opened' => 30_000, 'repair_deducted' => 40_000]);

        $figures = app(BuildStatementFigures::class)($this->contract, '2026-10', $draft);

        $this->assertContains('La retenue dépasse le reste à rembourser (30 000 F).', app(ValidateRemunerationStatement::class)->blockers($draft, $figures));
    }

    public function test_deducting_beyond_the_total_outstanding_is_a_field_error(): void
    {
        $this->oneDayEarning(100_000);

        try {
            $this->update($this->draft(), ['deducted_internet' => 15_000, 'deducted_spotify' => 2_500, 'deducted_manager' => 20_000]);
            $this->fail('Le prélèvement excessif devait être refusé.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('deducted', $e->errors());
        }
    }

    public function test_the_opening_balance_is_only_for_the_first_statement(): void
    {
        $this->validate($this->draft('2026-10-01'));

        $this->expectException(ValidationException::class);
        $this->update($this->draft('2026-11-01'), ['opening_manager' => 20_000]);
    }

    public function test_an_attached_payment_can_no_longer_be_cancelled(): void
    {
        $payment = $this->oneDayEarning(100_000);
        $this->validate($this->draft());

        $this->assertSame('PAYMENT_IN_VALIDATED_STATEMENT', $this->refusalCode(fn () => app(CancelPayment::class)($payment->fresh())));
    }

    public function test_a_month_not_over_cannot_be_validated(): void
    {
        // Le 2 novembre : novembre n'est pas fini, ses chiffres ne sont que partiels.
        $november = $this->draft('2026-11-01');

        $this->assertSame('STATEMENT_MONTH_NOT_OVER', $this->refusalCode(fn () => $this->validate($november)));
        $this->assertContains(
            'Le mois n\'est pas terminé : ses chiffres ne sont que partiels.',
            app(ValidateRemunerationStatement::class)->blockers($november, app(BuildStatementFigures::class)($this->contract, '2026-11', $november)),
        );
    }

    public function test_a_reconstituted_statement_takes_its_issue_date_and_is_not_sent(): void
    {
        $contract = VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-03-02']);
        $draft = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-03-01']);

        $validated = app(ValidateRemunerationStatement::class)($draft, User::factory()->create(), Carbon::parse('2026-04-03'), send: false);

        $this->assertSame(['2026-04-03', 'none'], [$validated->issued_on->toDateString(), $validated->delivery]);
        $this->assertSame('FR-2026-03-001', $validated->number);
    }

    public function test_an_ordinary_validation_is_issued_today_and_sent(): void
    {
        $validated = app(ValidateRemunerationStatement::class)($this->draft(), User::factory()->create());

        $this->assertSame(['2026-11-02', 'email'], [$validated->issued_on->toDateString(), $validated->delivery]);
    }

    public function test_issue_date_rules(): void
    {
        $contract = VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-03-02']);
        $april = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-04-01']);
        $validate = app(ValidateRemunerationStatement::class);

        // Après la fin du mois, et pas dans le futur.
        $this->assertArrayHasKey('issued_on', $validate->issueDateViolations($april, Carbon::parse('2026-04-30')));
        $this->assertArrayHasKey('issued_on', $validate->issueDateViolations($april, Carbon::parse('2026-11-03')));
        $this->assertSame([], $validate->issueDateViolations($april, Carbon::parse('2026-05-04')));

        // Jamais avant la fiche validée du mois précédent : avril arrêté tard, le 10/06.
        $april->update(['status' => 'validated', 'number' => 'FR-2026-04-001', 'issued_on' => '2026-06-10', 'figures' => []]);
        $may = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-05-01']);
        $this->assertSame(
            ['issued_on' => 'La date d\'établissement ne peut pas précéder celle de la fiche du mois précédent (10/06/2026).'],
            $validate->issueDateViolations($may, Carbon::parse('2026-06-01')),
        );
        $this->assertSame([], $validate->issueDateViolations($may, Carbon::parse('2026-06-10')));
    }

    public function test_a_wrong_issue_date_refuses_the_validation(): void
    {
        $this->expectException(ValidationException::class);
        app(ValidateRemunerationStatement::class)($this->draft(), User::factory()->create(), Carbon::parse('2026-10-15'));
    }

    public function test_the_draft_saves_its_issue_date(): void
    {
        $draft = $this->draft();

        app(UpdateRemunerationStatement::class)($draft, new UpdateRemunerationStatementData(issuedOn: '2026-11-01'));
        $this->assertSame('2026-11-01', $draft->refresh()->issued_on->toDateString());

        $this->expectException(ValidationException::class);
        app(UpdateRemunerationStatement::class)($draft, new UpdateRemunerationStatementData(issuedOn: '2026-10-20'));
    }

    public function test_a_number_is_never_reused_after_a_purge(): void
    {
        $contract = VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-03-02']);
        $first = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-03-01']);
        app(ValidateRemunerationStatement::class)($first, User::factory()->create(), Carbon::parse('2026-04-03'), send: false);
        RemunerationStatement::whereKey($first->id)->delete();

        $second = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-03-01']);
        $this->assertSame('FR-2026-03-002', app(ValidateRemunerationStatement::class)($second, User::factory()->create(), Carbon::parse('2026-04-03'), send: false)->number);
    }

    public function test_validating_a_statement_locks_its_vehicle_contract(): void
    {
        $locked = false;
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, '"vehicle_contracts"') && str_contains(strtolower($query->sql), 'for update')) {
                $locked = true;
            }
        });

        app(ValidateRemunerationStatement::class)($this->draft(), User::factory()->create());

        $this->assertTrue($locked);
    }

    public function test_the_draft_issue_date_can_be_cleared_and_is_kept_when_absent(): void
    {
        $draft = $this->draft();
        $update = app(UpdateRemunerationStatement::class);

        $update($draft, UpdateRemunerationStatementData::from(['issued_on' => '2026-11-01']));
        $update($draft->refresh(), UpdateRemunerationStatementData::from(['note' => 'relue']));
        $this->assertSame('2026-11-01', $draft->refresh()->issued_on->toDateString());

        $update($draft, UpdateRemunerationStatementData::from(['issued_on' => null]));
        $this->assertNull($draft->refresh()->issued_on);
    }

    public function test_an_issue_date_that_became_invalid_blocks_before_the_click(): void
    {
        $contract = VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-09-01']);
        $september = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-09-01', 'issued_on' => '2026-10-05']);
        // La fiche d'août, revalidée après coup, est arrêtée plus tard que la date saisie.
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create(['month' => '2026-08-01', 'issued_on' => '2026-10-20']);

        $validate = app(ValidateRemunerationStatement::class);
        $figures = app(BuildStatementFigures::class)($contract, '2026-09', $september);

        $this->assertContains('La date d\'établissement ne peut pas précéder celle de la fiche du mois précédent (20/10/2026).', $validate->blockers($september, $figures));
    }

    /**
     * Interrupteur éteint (2026-10-02) : la fiche partirait vers un propriétaire
     * qui ne peut pas la voir. La validation sans envoi, geste de la reconstitution, passe.
     */
    public function test_switched_off_only_validation_without_sending_passes(): void
    {
        config(['remuneration.owner_visible' => false]);
        $statement = $this->draft();
        $by = User::factory()->create();

        $this->assertSame('STATEMENTS_HIDDEN_FROM_OWNERS', $this->refusalCode(
            fn () => app(ValidateRemunerationStatement::class)($statement, $by, null, true),
        ));
        $this->assertSame('draft', $statement->refresh()->status);

        $validated = app(ValidateRemunerationStatement::class)($statement, $by, null, false);
        $this->assertSame('validated', $validated->status);
        $this->assertSame('none', $validated->delivery);
    }

    /** Octobre 2026 : 22 jours ouvrés, payés au net journalier de la fabrique (5 871), sauf `$skip`. */
    private function octoberPaid(int $skip = 0): void
    {
        $this->contract->update(['daily_amount' => 6112, 'daily_tax' => 241]);
        $days = collect(Carbon::parse('2026-10-01')->toPeriod('2026-10-31'))->reject->isWeekend()->map->toDateString()->values();
        foreach ($days->slice($skip) as $day) {
            Payment::factory()->onDay($day)->create(['vehicle_contract_id' => $this->contract->id, 'net_amount' => 5871]);
        }
    }

    private const GAP_MESSAGE = 'Les jours comptabilisés (22 × 5 871 F = 129 162 F) ne correspondent pas à l\'argent reçu (123 291 F) : 1 jour(s) comptabilisé(s) sans paiement';

    public function test_a_statement_with_a_gap_cannot_be_validated(): void
    {
        $this->octoberPaid(skip: 1);

        try {
            $this->validate($this->draft());
            $this->fail('La validation aurait dû être refusée.');
        } catch (ValidationException $e) {
            $this->assertSame(self::GAP_MESSAGE, $e->errors()['gap'][0]);
        }
    }

    public function test_blockers_announce_the_gap_before_validation(): void
    {
        $this->octoberPaid(skip: 1);
        $draft = $this->draft();

        $blockers = app(ValidateRemunerationStatement::class)->blockers($draft, app(BuildStatementFigures::class)($this->contract, '2026-10', $draft));

        $this->assertContains(self::GAP_MESSAGE, $blockers);
    }

    public function test_a_statement_without_gap_validates(): void
    {
        $this->octoberPaid();

        $statement = $this->validate($this->draft());

        $this->assertEquals(22 * 5871, $statement->figures['total_revenue']);
        $this->assertEquals(0, $statement->figures['gap']);
    }

    public function test_a_pending_payment_on_a_pause_day_blocks_validation(): void
    {
        $this->octoberPaid(skip: 1);
        VehiclePause::factory()->forContract($this->contract)->create(['start_date' => '2026-10-01', 'end_date' => '2026-10-01', 'reason_type' => 'agent_leave']);
        Payment::factory()->onDay('2026-10-01')->status('pending')->create(['vehicle_contract_id' => $this->contract->id, 'net_amount' => 5871]);
        $draft = $this->draft();

        $blockers = app(ValidateRemunerationStatement::class)->blockers($draft, app(BuildStatementFigures::class)($this->contract, '2026-10', $draft));

        $this->assertContains('1 paiement(s) tombent sur des jours de pause ou d\'immobilisation : à annuler avant la validation.', $blockers);
    }

    public function test_a_recovered_payment_from_a_pause_day_blocks_validation(): void
    {
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->octoberPaid(skip: 1);
        RemunerationStatement::factory()->for($this->contract, 'contract')->validated()->create(['month' => '2026-10-01']);
        Payment::query()->update(['remuneration_statement_id' => RemunerationStatement::first()->id]);
        VehiclePause::factory()->forContract($this->contract)->create(['start_date' => '2026-10-01', 'end_date' => '2026-10-01', 'reason_type' => 'agent_leave']);
        // Validé après la fiche d'octobre : recouvré en novembre, alors que c'était un jour de pause.
        Payment::factory()->onDay('2026-10-01')->create(['vehicle_contract_id' => $this->contract->id, 'net_amount' => 5871]);
        foreach (collect(Carbon::parse('2026-11-02')->toPeriod('2026-11-30'))->reject->isWeekend() as $day) {
            Payment::factory()->onDay($day->toDateString())->create(['vehicle_contract_id' => $this->contract->id, 'net_amount' => 5871]);
        }
        $november = $this->draft('2026-11-01');

        $blockers = app(ValidateRemunerationStatement::class)->blockers($november, app(BuildStatementFigures::class)($this->contract, '2026-11', $november));

        $this->assertContains('1 paiement(s) tombent sur des jours de pause ou d\'immobilisation : à annuler avant la validation.', $blockers);
    }

    public function test_the_issue_date_may_be_the_benin_day_between_midnight_and_one(): void
    {
        $contract = VehicleContract::factory()->create(['daily_amount' => 0, 'daily_tax' => 0, 'start_date' => '2026-03-02']);
        $april = RemunerationStatement::factory()->for($contract, 'contract')->create(['month' => '2026-04-01']);
        Carbon::setTestNow('2026-11-02 23:30:00');

        $this->assertSame([], app(ValidateRemunerationStatement::class)->issueDateViolations($april, Carbon::parse('2026-11-03')));
    }
}
