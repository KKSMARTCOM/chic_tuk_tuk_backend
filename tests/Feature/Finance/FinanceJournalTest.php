<?php

namespace Tests\Feature\Finance;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Les traces de Finance, sorties du journal commun, écrivent les mêmes phrases (2026-12). */
class FinanceJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_de_finance_ecrit_les_memes_phrases(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create(['name' => 'Koffi Test']);
        $payment = Payment::factory()->create([
            'driver_id' => Driver::factory()->create(['user_id' => $user->id])->id,
            'amount' => 15_000,
        ]);

        app(FinanceJournal::class)->paymentCancelled($payment->load('driver.user'));

        $line = Activity::query()->where('event', ActivityEvent::PaymentCancelled->value)->sole();
        $this->assertSame('a annulé le paiement de 15 000 FCFA de Koffi Test', $line->description);
    }

    public function test_la_generation_du_soir_ecrit_au_nom_du_systeme(): void
    {
        app(FinanceJournal::class)->dailyPaymentsGenerated(12);

        $line = Activity::query()->where('event', ActivityEvent::DailyPaymentsGenerated->value)->sole();
        $this->assertSame('a généré 12 paiements journaliers', $line->description);
        $this->assertSame('Système', $line->properties['actor']);
        $this->assertSame(12, $line->properties['count']);
    }
}
