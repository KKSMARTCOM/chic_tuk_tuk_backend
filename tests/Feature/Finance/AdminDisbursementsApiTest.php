<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Mail\DisbursementMail;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdminDisbursementsApiTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['view-disbursements', 'create-disbursements', 'edit-disbursements'];

    private VehicleContract $contract;

    private int $month = 7;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-22 09:00:00');
        Storage::fake('local');
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        $owner = User::factory()->profil(Profil::Owner)->create();
        $vehicle = Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => '2EV2338 RB']);
        $this->contract = VehicleContract::factory()->forVehicle($vehicle)->create(['start_date' => '2026-07-01']);
        $this->statement(100_000);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function statement(float $balance, string $status = 'validated', array $extra = []): RemunerationStatement
    {
        return RemunerationStatement::factory()->for($this->contract, 'contract')->create([
            'month' => sprintf('2026-%02d-01', $this->month++), 'status' => $status, 'balance_due' => $balance,
            'number' => $status === 'draft' ? null : 'FR-'.uniqid(), 'figures' => [],
        ] + $extra);
    }

    private function as(array $permissions = self::ALL): self
    {
        $user = User::factory()->profil(Profil::Admin)->create(['name' => 'Awa Dossou', 'password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function record(array $fields = [], array $permissions = self::ALL)
    {
        return $this->as($permissions)->post("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements",
            $fields + ['paid_on' => '2026-10-20', 'amount' => 50_000, 'method' => 'mobile_money'], ['Accept' => 'application/json']);
    }

    public function test_the_summary_counts_validated_statements_and_recorded_disbursements(): void
    {
        $this->statement(40_000, 'draft');
        $this->statement(30_000, 'cancelled');
        $this->statement(20_000, 'validated', ['delivery' => 'none']);
        OwnerDisbursement::create(['vehicle_contract_id' => $this->contract->id, 'paid_on' => '2026-10-01', 'amount' => 5_000, 'method' => 'mobile_money', 'status' => 'cancelled']);
        OwnerDisbursement::create(['vehicle_contract_id' => $this->contract->id, 'paid_on' => '2026-10-02', 'amount' => 15_000, 'method' => 'bank_transfer', 'status' => 'recorded']);

        $this->as()->getJson("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements")
            ->assertOk()
            ->assertJsonPath('summary.net_earned', 120_000)
            ->assertJsonPath('summary.disbursed', 15_000)
            ->assertJsonPath('summary.outstanding', 105_000)
            ->assertJsonCount(2, 'disbursements');
    }

    public function test_recording_up_to_the_outstanding_passes_and_beyond_is_refused(): void
    {
        $this->record(['amount' => 100_000])->assertOk()->assertJsonPath('summary.outstanding', 0);

        $this->record(['amount' => 0.01])
            ->assertStatus(422)
            ->assertJsonPath('code', 'DISBURSEMENT_EXCEEDS_OUTSTANDING')
            ->assertJsonPath('outstanding', 0);
    }

    public function test_field_rules(): void
    {
        foreach ([
            'paid_on' => ['paid_on' => '2026-10-23'],
            'paid_on ' => ['paid_on' => '2026-06-30'],
            'amount' => ['amount' => 0],
            'amount ' => ['amount' => 10.555],
            'method' => ['method' => 'cash'],
            'proof' => ['proof' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
        ] as $field => $values) {
            $this->record($values)->assertStatus(422)->assertJsonValidationErrors(trim($field));
        }
        $this->assertSame(0, OwnerDisbursement::count());
    }

    public function test_recording_locks_the_vehicle_contract(): void
    {
        $locked = false;
        DB::listen(function ($query) use (&$locked) {
            if (str_contains($query->sql, '"vehicle_contracts"') && str_contains(strtolower($query->sql), 'for update')) {
                $locked = true;
            }
        });

        $this->record()->assertOk();

        $this->assertTrue($locked);
    }

    public function test_the_proof_is_stored_and_downloaded(): void
    {
        $response = $this->record(['proof' => UploadedFile::fake()->create('recu.pdf', 20, 'application/pdf')])->assertOk();
        $disbursement = OwnerDisbursement::sole();

        $this->assertTrue($response->json('disbursements.0.has_proof'));
        Storage::disk('local')->assertExists($disbursement->proof_path);
        $this->assertStringStartsWith("disbursements/{$this->contract->id}/", $disbursement->proof_path);
        $this->as()->get("/api/v1/admin/disbursements/{$disbursement->id}/proof")->assertOk();
    }

    public function test_permissions(): void
    {
        $this->record([], ['view-disbursements'])->assertForbidden();
        $this->as(['create-disbursements'])->getJson("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements")->assertForbidden();
    }

    public function test_the_journal_traces_the_recording(): void
    {
        $this->record(['amount' => 50_000])->assertOk();

        $entry = Activity::query()->where('event', 'payment.disbursement_recorded')->sole();
        $this->assertStringContainsString('2EV2338 RB', $entry->description);
        $this->assertStringContainsString('50 000', $entry->description);
    }

    private function correct(OwnerDisbursement $d, array $fields)
    {
        return $this->as()->post("/api/v1/admin/disbursements/{$d->id}", $fields + ['_method' => 'PATCH'], ['Accept' => 'application/json']);
    }

    public function test_a_correction_counts_the_previous_amount(): void
    {
        $this->record(['amount' => 60_000])->assertOk();
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['amount' => 100_000])->assertOk()->assertJsonPath('summary.outstanding', 0);
        $this->correct($d, ['amount' => 100_000.01])->assertStatus(422)->assertJsonPath('code', 'DISBURSEMENT_EXCEEDS_OUTSTANDING');
    }

    public function test_replacing_the_proof_deletes_the_old_file(): void
    {
        $this->record(['proof' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertOk();
        $d = OwnerDisbursement::sole();
        $old = $d->proof_path;

        $this->correct($d, ['proof' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])->assertOk();

        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($d->fresh()->proof_path);
    }

    public function test_remove_proof_deletes_the_file(): void
    {
        $this->record(['proof' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertOk();
        $d = OwnerDisbursement::sole();
        $old = $d->proof_path;

        $this->correct($d, ['remove_proof' => '1'])->assertOk()->assertJsonPath('disbursements.0.has_proof', false);

        Storage::disk('local')->assertMissing($old);
    }

    public function test_a_failed_write_leaves_no_file(): void
    {
        $this->record(['amount' => 60_000])->assertOk();
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['amount' => 200_000, 'proof' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])->assertStatus(422);

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($d->fresh()->proof_path);
    }

    public function test_cancel_needs_a_reason_and_happens_once(): void
    {
        $this->record()->assertOk();
        $d = OwnerDisbursement::sole();

        $this->as()->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => ''])->assertStatus(422);
        $this->as()->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => 'Doublon'])->assertOk()->assertJsonPath('summary.disbursed', 0);
        $this->as()->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => 'Doublon'])->assertStatus(409)->assertJsonPath('code', 'DISBURSEMENT_CANCELLED');
        $this->correct($d, ['amount' => 10_000])->assertStatus(409)->assertJsonPath('code', 'DISBURSEMENT_CANCELLED');
    }

    public function test_a_cancelled_disbursement_stays_listed_with_its_reason(): void
    {
        $this->record()->assertOk();
        $d = OwnerDisbursement::sole();

        $this->as()->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => 'Doublon'])
            ->assertOk()
            ->assertJsonPath('disbursements.0.status', 'cancelled')
            ->assertJsonPath('disbursements.0.cancellation_reason', 'Doublon');
    }

    public function test_the_journal_traces_only_changed_fields(): void
    {
        $this->record(['amount' => 50_000, 'reference' => 'MM-1'])->assertOk();
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['amount' => 60_000, 'reference' => 'MM-1'])->assertOk();

        $changes = Activity::query()->where('event', 'payment.disbursement_updated')->sole()->properties['changes'];
        $this->assertSame(['amount'], array_keys($changes));
    }

    public function test_correcting_and_cancelling_need_the_edit_permission(): void
    {
        $this->record()->assertOk();
        $d = OwnerDisbursement::sole();

        $this->as(['view-disbursements', 'create-disbursements'])->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => 'x'])->assertForbidden();
    }

    public function test_recording_notifies_the_owner_but_correcting_and_cancelling_do_not(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-01']);

        $this->record()->assertOk();
        $this->assertSame(1, Notification::count());

        $d = OwnerDisbursement::sole();
        $this->correct($d, ['amount' => 40_000])->assertOk();
        $this->as()->postJson("/api/v1/admin/disbursements/{$d->id}/cancel", ['reason' => 'Erreur'])->assertOk();
        $this->assertSame(1, Notification::count());
    }

    public function test_a_negative_outstanding_still_lets_a_correction_that_does_not_raise_the_amount(): void
    {
        $this->record(['amount' => 100_000])->assertOk();
        RemunerationStatement::query()->update(['balance_due' => 50_000]);
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['amount' => 100_000, 'reference' => 'MM-9'])->assertOk();
        $this->correct($d, ['amount' => 80_000])->assertOk();
        $this->correct($d, ['amount' => 90_000])->assertStatus(422)->assertJsonPath('code', 'DISBURSEMENT_EXCEEDS_OUTSTANDING');
    }

    public function test_a_correction_can_clear_the_reference_and_the_note(): void
    {
        $this->record(['reference' => 'MM-1', 'note' => 'À vérifier'])->assertOk();
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['reference' => '', 'note' => ''])->assertOk();

        $this->assertNull($d->fresh()->reference);
        $this->assertNull($d->fresh()->note);
    }

    public function test_a_write_failing_after_the_proof_is_stored_leaves_no_file(): void
    {
        OwnerDisbursement::saving(fn () => throw new \RuntimeException('panne'));

        $this->record(['proof' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertStatus(500);

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_correction_failing_after_the_proof_is_stored_leaves_the_old_file_only(): void
    {
        $this->record(['proof' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertOk();
        $old = OwnerDisbursement::sole()->proof_path;
        OwnerDisbursement::saving(fn () => throw new \RuntimeException('panne'));

        $this->correct(OwnerDisbursement::sole(), ['proof' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])->assertStatus(500);

        $this->assertSame([$old], Storage::disk('local')->allFiles());
    }

    public function test_an_empty_correction_is_not_journaled_and_a_same_named_proof_is(): void
    {
        $this->record(['proof' => UploadedFile::fake()->create('recu.pdf', 10, 'application/pdf')])->assertOk();
        $d = OwnerDisbursement::sole();

        $this->correct($d, ['amount' => 50_000])->assertOk();
        $this->assertSame(0, Activity::query()->where('event', 'payment.disbursement_updated')->count());

        $this->correct($d, ['proof' => UploadedFile::fake()->create('recu.pdf', 10, 'application/pdf')])->assertOk();
        $this->assertSame(1, Activity::query()->where('event', 'payment.disbursement_updated')->count());
    }

    public function test_a_contract_without_start_date_accepts_any_past_date(): void
    {
        $this->contract->update(['status' => 'pending', 'start_date' => null]);

        $this->record(['paid_on' => '2020-01-01'])->assertOk();
    }

    public function test_a_failing_notification_does_not_turn_a_recorded_disbursement_into_an_error(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-01']);
        Notification::creating(fn () => throw new \RuntimeException('panne'));

        $this->record()->assertOk();
        $this->assertSame(1, OwnerDisbursement::count());
    }

    public function test_the_notify_from_setting_is_read_as_a_date(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-20 00:00:00']);

        $this->record(['paid_on' => '2026-10-20'])->assertOk();

        $this->assertSame(1, Notification::count());
    }

    public function test_the_payment_form_lists_contracts_with_a_validated_statement_and_their_outstanding(): void
    {
        $this->record(['amount' => 30_000])->assertOk();
        // Un contrat sans fiche validée n'a rien à recevoir : il n'est pas proposé.
        $other = VehicleContract::factory()->forVehicle(Vehicle::factory()->create())->create(['start_date' => '2026-07-01']);
        RemunerationStatement::factory()->for($other, 'contract')->create(['month' => '2026-07-01', 'status' => 'draft', 'figures' => []]);

        $this->as(['create-disbursements'])->getJson('/api/v1/admin/disbursements/contracts')
            ->assertOk()
            ->assertJsonCount(1, 'contracts')
            ->assertJsonPath('contracts.0.id', $this->contract->id)
            ->assertJsonPath('contracts.0.vehicle_number', '2EV2338 RB')
            ->assertJsonPath('contracts.0.owner_name', $this->contract->vehicle->owner->name)
            ->assertJsonPath('contracts.0.outstanding', 70_000);
    }

    public function test_the_payment_form_list_needs_the_create_permission(): void
    {
        $this->as(['view-disbursements'])->getJson('/api/v1/admin/disbursements/contracts')->assertForbidden();
    }

    public function test_today_is_the_benin_date_between_midnight_and_one(): void
    {
        // 23:30 UTC = 00:30 le 23 au Bénin : un versement du 23 n'est pas dans le futur.
        Carbon::setTestNow('2026-10-22 23:30:00');

        $this->record(['paid_on' => '2026-10-23'])->assertOk();
        $this->record(['paid_on' => '2026-10-24'])->assertStatus(422)->assertJsonValidationErrors('paid_on');
    }

    public function test_recording_mails_the_owner_with_the_proof(): void
    {
        Mail::fake();
        config(['remuneration.disbursement_notify_from' => '2026-10-01']);
        $this->contract->vehicle->owner->update(['name' => 'Ange BITI', 'email' => 'ange@example.com']);

        $this->record(['amount' => 50_000, 'proof' => UploadedFile::fake()->create('recu.pdf', 20, 'application/pdf')])->assertOk();

        Mail::assertQueued(DisbursementMail::class, function (DisbursementMail $mail) {
            $mail->assertSeeInText('Bonjour Ange BITI,');
            $mail->assertSeeInText('Veuillez trouver en pièce jointe la preuve du versement de 50 000 F effectué le 20/10/2026');
            $mail->assertSeeInText('2EV2338 RB');
            $mail->assertSeeInText('Service Comptabilité');

            return $mail->hasTo('ange@example.com') && count($mail->attachments()) === 1;
        });
    }

    public function test_without_proof_the_mail_only_announces_the_disbursement(): void
    {
        Mail::fake();
        config(['remuneration.disbursement_notify_from' => '2026-10-01']);

        $this->record()->assertOk();

        Mail::assertQueued(DisbursementMail::class, function (DisbursementMail $mail) {
            $mail->assertSeeInText('Nous vous informons du versement de 50 000 F effectué le 20/10/2026');
            $mail->assertDontSeeInText('pièce jointe');

            return $mail->attachments() === [];
        });
    }

    public function test_old_disbursements_corrections_and_owners_without_email_send_no_mail(): void
    {
        Mail::fake();
        config(['remuneration.disbursement_notify_from' => '2026-10-21']);

        // Daté d'avant la livraison : la régularisation reste silencieuse.
        $this->record(['paid_on' => '2026-10-20'])->assertOk();
        $this->correct(OwnerDisbursement::sole(), ['amount' => 40_000])->assertOk();
        // Sans adresse : la notification seule.
        $this->contract->vehicle->owner->update(['email' => null]);
        $this->record(['paid_on' => '2026-10-22', 'amount' => 10_000])->assertOk();

        Mail::assertNothingQueued();
        $this->assertSame(1, Notification::count());
    }
}
