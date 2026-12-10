<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

/** Qui est prévenu des paiements, versements et fiches, depuis le domaine Finance (2026-12). */
class FinanceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
    }

    public function test_un_paiement_valide_previent_l_agent_seul(): void
    {
        $agent = User::factory()->profil(Profil::Driver)->create(['is_active' => true]);
        User::factory()->profil(Profil::Admin)->create(['is_active' => true]);
        $payment = Payment::factory()->create([
            'driver_id' => Driver::factory()->create(['user_id' => $agent->id])->id,
            'amount' => 6_112, 'net_amount' => 5_871, 'payment_date' => '2026-12-04',
        ]);

        app(FinanceNotifications::class)->paymentValidated($payment->load('driver.user'));

        $only = Notification::query()->sole();
        $this->assertSame($agent->id, $only->user_id);
        $this->assertSame('Paiement validé', $only->title);
        $this->assertStringContainsString('6 112', $only->message);
    }

    public function test_un_versement_avant_la_date_de_livraison_reste_silencieux(): void
    {
        Mail::fake();
        config(['remuneration.disbursement_notify_from' => '2026-12-01']);
        $owner = User::factory()->profil(Profil::Owner)->create(['email' => 'paul@chictuktuk.com']);
        $contract = VehicleContract::factory()->create([
            'vehicle_id' => Vehicle::factory()->create(['owner_id' => $owner->id])->id, 'owner_id' => $owner->id,
        ]);
        $disbursement = OwnerDisbursement::create([
            'vehicle_contract_id' => $contract->id, 'paid_on' => '2026-11-30', 'amount' => 50_000,
            'method' => 'mobile_money', 'status' => 'recorded',
        ]);

        app(FinanceNotifications::class)->disbursementRecorded($disbursement);

        $this->assertSame(0, Notification::query()->count());
        Mail::assertNothingQueued();
        $this->assertNull($disbursement->refresh()->owner_notified_at);
    }
}
