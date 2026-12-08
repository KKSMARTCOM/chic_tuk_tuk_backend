<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Actions\BuildStatementFigures;
use App\Domains\Finance\Application\Jobs\IssueRemunerationStatement;
use App\Domains\Finance\Application\Mail\RemunerationStatementMail;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IssueRemunerationStatementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-02 09:00:00');
        config(['remuneration.first_month' => '2026-10']);
        Storage::fake('local');
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function validated(): RemunerationStatement
    {
        $owner = User::factory()->create(['email' => 'proprio@example.com', 'name' => 'Ange BITI']);
        $contract = VehicleContract::factory()
            ->forVehicle(Vehicle::factory()->create(['owner_id' => $owner->id]))
            ->create(['start_date' => '2026-10-01']);

        return RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2026-10-01',
            'number' => 'FR-2026-10-001',
            'figures' => app(BuildStatementFigures::class)($contract, '2026-10')->toArray(),
        ]);
    }

    private function issue(RemunerationStatement $statement): void
    {
        app()->call([new IssueRemunerationStatement($statement->id), 'handle']);
    }

    public function test_it_stores_the_pdf_notifies_and_mails_the_owner(): void
    {
        $statement = $this->validated();

        $this->issue($statement);

        $statement->refresh();
        $this->assertSame('statements/2026/FR-2026-10-001.pdf', $statement->pdf_path);
        Storage::disk('local')->assertExists($statement->pdf_path);
        $this->assertNotNull($statement->sent_at);
        $this->assertDatabaseHas('notifications', ['title' => 'Fiche de rémunération d\'octobre 2026']);
        Mail::assertQueued(RemunerationStatementMail::class, fn ($mail) => $mail->hasTo('proprio@example.com'));
    }

    public function test_running_twice_sends_once(): void
    {
        $statement = $this->validated();

        $this->issue($statement);
        $this->issue($statement);

        Mail::assertQueued(RemunerationStatementMail::class, 1);
    }

    public function test_the_mail_elides_the_month_article(): void
    {
        $mail = new RemunerationStatementMail($this->validated());

        $mail->assertSeeInText('relative au mois d\'octobre 2026');
    }

    /** Le ton du comptable (2026-10-26) : le nom, la phrase d'usage, la signature du service. */
    public function test_the_mail_speaks_like_the_accounting_service(): void
    {
        $mail = new RemunerationStatementMail($this->validated());

        $mail->assertSeeInText('Bonjour Ange BITI,');
        $mail->assertSeeInText('votre fiche de rémunération propriétaire Chic Tuk Tuk relative au mois d\'octobre 2026');
        $mail->assertSeeInText('Nous vous remercions pour votre confiance');
        $mail->assertSeeInText('Service Comptabilité');
        $mail->assertSeeInHtml('Service Comptabilité');
    }

    public function test_the_notification_names_the_vehicle_mid_sentence(): void
    {
        $statement = $this->validated();
        $statement->contract->vehicle->update(['vehicle_number' => '20BJ5689']);

        $this->issue($statement);

        $this->assertDatabaseHas('notifications', [
            'message' => 'Votre fiche de rémunération FR-2026-10-001 pour le véhicule 20BJ5689 est disponible : solde dû 0 FCFA.',
        ]);
    }

    public function test_a_statement_validated_without_sending_gets_its_pdf_and_nothing_else(): void
    {
        $statement = $this->validated();
        $statement->update(['delivery' => 'none', 'issued_on' => '2026-11-02']);

        $this->issue($statement);

        $statement->refresh();
        Storage::disk('local')->assertExists($statement->pdf_path);
        $this->assertNotNull($statement->pdf_generated_at);
        $this->assertNull($statement->sent_at);
        Mail::assertNothingQueued();
        $this->assertDatabaseCount('notifications', 0);
    }
}
