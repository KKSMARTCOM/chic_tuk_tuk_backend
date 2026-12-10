<?php

namespace Tests\Feature\Finance;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Les paiements vus de l'administration — ex-Admin\PaymentController (P2).
 *
 * ⚠️ Règles décidées le 2026-09-26 :
 *  - on ne modifie et on ne supprime qu'un paiement EN ATTENTE ; un paiement validé
 *    s'annule ;
 *  - la modification ne change ni le type, ni l'agent, ni le contrat du paiement ;
 *  - on ne valide qu'un paiement en attente ; on n'annule pas deux fois ;
 *  - les plafonds (commission restante, solde du contrat véhicule) ne comptent plus les
 *    paiements ANNULÉS comme payés.
 */
class AdminPaymentsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Valider ou annuler notifie l'agent : aucun envoi réel pendant les tests.
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
    }

    private function login(array $permissions): string
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');
    }

    private function asBearer(string $token): self
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    /** Un agent sous contrat actif, sur un véhicule sous contrat véhicule de 24 mois. */
    private function contractedDriver(float $vehicleTotal = 3_100_000): DriverContract
    {
        $vehicle = Vehicle::factory()->create();
        $vehicleContract = VehicleContract::factory()->forVehicle($vehicle)->create(['total_amount' => $vehicleTotal]);

        return DriverContract::factory()->forVehicleContract($vehicleContract)->create();
    }

    private function commission(Driver $driver, float $amount): Commission
    {
        return Commission::create([
            'driver_id' => $driver->id,
            'booking_id' => Booking::factory()->completed($driver)->create()->id,
            'amount' => $amount,
            'date' => '2026-09-20',
            'status' => 'active',
        ]);
    }

    /** Un paiement journalier de contrat, tel que `app:generate-daily` le crée. */
    private function dailyPayment(DriverContract $contract, string $status = 'pending'): Payment
    {
        return Payment::factory()->status($status)->create([
            'driver_id' => $contract->driver_id,
            'driver_contract_id' => $contract->id,
            'vehicle_contract_id' => $contract->vehicle_contract_id,
            'payment_type' => 'contract',
            'amount' => 6112,
            'net_amount' => 6112 - 241,
            'payment_method' => 'other',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'payment_type' => 'commission',
            'amount' => 500,
            'payment_method' => 'mobile_money',
            'payment_date' => '2026-09-25',
        ], $overrides);
    }

    // ----- Lectures ----------------------------------------------------------------------

    public function test_reads_require_view_payments(): void
    {
        $payment = $this->dailyPayment($this->contractedDriver());
        $token = $this->login(['view-commissions']);

        $this->asBearer($token)->getJson('/api/v1/admin/payments')->assertForbidden();
        $this->asBearer($token)->getJson("/api/v1/admin/payments/{$payment->id}")->assertForbidden();
    }

    public function test_the_list_filters_and_announces_what_each_payment_allows(): void
    {
        $contract = $this->contractedDriver();
        $pending = $this->dailyPayment($contract);
        $completed = $this->dailyPayment($contract, 'completed');
        $cancelled = $this->dailyPayment($contract, 'cancelled');

        $response = $this->asBearer($this->login(['view-payments']))
            ->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonPath('stats.pending_payments_count', 1)
            ->assertJsonPath('stats.validated_payments_count', 1)
            ->assertJsonPath('stats.cancelled_payments_count', 1);

        $rows = collect($response->json('payments'))->keyBy('id');
        $this->assertTrue($rows[$pending->id]['is_editable']);
        $this->assertTrue($rows[$pending->id]['can_validate']);
        $this->assertTrue($rows[$pending->id]['is_deletable']);
        $this->assertFalse($rows[$completed->id]['can_validate']);
        $this->assertTrue($rows[$completed->id]['can_cancel']);
        $this->assertFalse($rows[$completed->id]['is_deletable']);
        // Masqué par défaut depuis le 2026-10-01 : le filtre « Annulé » le montre.
        $this->assertFalse($rows->has($cancelled->id));
        $this->assertSame(24, $rows[$pending->id]['contract_months']);
        $cancelledRow = $this->asBearer($this->login(['view-payments']))
            ->getJson('/api/v1/admin/payments?filter[status]=cancelled')->json('payments.0');
        $this->assertSame($cancelled->id, $cancelledRow['id']);
        $this->assertFalse($cancelledRow['can_cancel']);

        $this->asBearer($this->login(['view-payments']))
            ->getJson('/api/v1/admin/payments?filter[status]=pending')
            ->assertJsonCount(1, 'payments');
    }

    public function test_search_does_not_escape_the_other_filters(): void
    {
        // Défaut corrigé : `->orWhere('reference_number', …)` n'était pas groupé, et une
        // référence trouvée passait outre le filtre d'agent et de statut.
        $mine = $this->contractedDriver();
        $other = $this->contractedDriver();
        Payment::factory()->create(['driver_id' => $other->driver_id, 'payment_type' => 'commission', 'reference_number' => 'REF-42']);

        $this->asBearer($this->login(['view-payments']))
            ->getJson('/api/v1/admin/payments?'.http_build_query(['filter' => ['driver_id' => $mine->driver_id, 'search' => 'REF-42']]))
            ->assertOk()
            ->assertJsonCount(0, 'payments');
    }

    /** Paginée côté serveur depuis le 2026-09-28 : les paiements journaliers s'accumulent sans fin. */
    public function test_the_list_is_paginated_and_sorted_by_the_server(): void
    {
        $contract = $this->contractedDriver();
        foreach (range(1, 30) as $day) {
            Payment::factory()->create([
                'driver_id' => $contract->driver_id,
                'payment_type' => 'commission',
                'amount' => 1000 + $day,
                'payment_date' => sprintf('2026-08-%02d', $day),
            ]);
        }

        $token = $this->login(['view-payments']);

        // Par défaut : les plus récents d'abord, 25 par page, et les compteurs sur TOUT.
        $this->asBearer($token)->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonCount(25, 'payments')
            ->assertJsonPath('payments.0.payment_date', '2026-08-30')
            ->assertJsonPath('pagination', ['current_page' => 1, 'last_page' => 2, 'per_page' => 25, 'total' => 30]);

        $this->asBearer($token)->getJson('/api/v1/admin/payments?page=2')
            ->assertJsonCount(5, 'payments')
            ->assertJsonPath('pagination.current_page', 2);

        // Le tri porte sur toute la liste, pas sur la page.
        $this->asBearer($token)->getJson('/api/v1/admin/payments?sort=amount')
            ->assertJsonPath('payments.0.amount', 1001);

        $this->asBearer($token)->getJson('/api/v1/admin/payments?sort=driver_id')
            ->assertStatus(400)
            ->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    /** Les commissions de la situation de l'agent : les paiements annulés ne comptent pas. */
    public function test_the_detail_summarises_the_driver_commissions(): void
    {
        $contract = $this->contractedDriver();
        $this->commission($contract->driver, 1000);
        $payment = Payment::factory()->create(['driver_id' => $contract->driver_id, 'payment_type' => 'commission', 'amount' => 300]);
        Payment::factory()->status('cancelled')->create(['driver_id' => $contract->driver_id, 'payment_type' => 'commission', 'amount' => 200]);

        $this->asBearer($this->login(['view-payments']))->getJson("/api/v1/admin/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('payment.id', $payment->id)
            ->assertJsonPath('driver_situation.commissions.due', 1000)
            ->assertJsonPath('driver_situation.commissions.paid', 300)
            ->assertJsonPath('driver_situation.commissions.balance', 700);
    }

    public function test_payable_drivers_are_those_under_active_contract(): void
    {
        $contract = $this->contractedDriver();
        $without = Driver::factory()->create();

        $ids = collect($this->asBearer($this->login(['create-payments']))
            ->getJson('/api/v1/admin/payments/payable-drivers')
            ->assertOk()
            ->json())->pluck('id');

        $this->assertContains($contract->driver_id, $ids);
        $this->assertNotContains($without->id, $ids);
    }

    public function test_subscription_payment_options_include_only_drivers_with_a_remaining_balance(): void
    {
        $driver = Driver::factory()->create();
        $subscription = Booking::factory()->create([
            'driver_id' => $driver->id,
            'is_recurring' => true,
            'status' => 'completed',
            'driver_earning' => 5000,
        ]);
        $otherDriver = Driver::factory()->create();
        $token = $this->login(['create-payments']);

        $drivers = $this->asBearer($token)
            ->getJson('/api/v1/admin/payments/payable-drivers?type=subscription_revenue')
            ->assertOk()
            ->json();
        $this->assertContains($driver->id, collect($drivers)->pluck('id'));
        $this->assertNotContains($otherDriver->id, collect($drivers)->pluck('id'));

        $this->asBearer($token)
            ->getJson("/api/v1/admin/payments/payable-drivers/{$driver->id}/subscriptions")
            ->assertOk()
            ->assertJsonPath('0.subscription_booking_id', $subscription->id)
            ->assertJsonPath('0.balance_due', 5000);
    }

    // ----- Création ----------------------------------------------------------------------

    public function test_a_commission_payment_is_completed_and_attached_to_the_active_contract(): void
    {
        $contract = $this->contractedDriver();
        $this->commission($contract->driver, 1000);

        $this->asBearer($this->login(['create-payments']))
            ->postJson('/api/v1/admin/payments', $this->payload(['driver_id' => $contract->driver_id]))
            ->assertCreated()
            ->assertJsonPath('payment.status', 'completed')
            ->assertJsonPath('payment.payment_type', 'commission');

        $this->assertDatabaseHas('payments', [
            'driver_id' => $contract->driver_id,
            'driver_contract_id' => $contract->id,
            'amount' => 500,
        ]);
    }

    public function test_creation_requires_its_permission(): void
    {
        $contract = $this->contractedDriver();

        $this->asBearer($this->login(['view-payments', 'edit-payments']))
            ->postJson('/api/v1/admin/payments', $this->payload(['driver_id' => $contract->driver_id]))
            ->assertForbidden();
    }

    public function test_cancelled_payments_do_not_eat_the_commission_left_to_pay(): void
    {
        // Défaut corrigé : un paiement ANNULÉ comptait comme payé, et bloquait le vrai.
        $contract = $this->contractedDriver();
        $this->commission($contract->driver, 1000);
        Payment::factory()->status('cancelled')->create(['driver_id' => $contract->driver_id, 'payment_type' => 'commission', 'amount' => 800]);

        $token = $this->login(['create-payments']);

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload(['driver_id' => $contract->driver_id, 'amount' => 900]))
            ->assertCreated();

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload(['driver_id' => $contract->driver_id, 'amount' => 200]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_EXCEEDS_BALANCE');
    }

    public function test_subscription_revenue_payments_are_assigned_to_one_of_the_drivers_earned_subscriptions(): void
    {
        $driver = Driver::factory()->create();
        $subscription = Booking::factory()->create([
            'driver_id' => $driver->id,
            'is_recurring' => true,
            'status' => 'completed',
            'driver_earning' => 5000,
        ]);
        $otherDriver = Driver::factory()->create();
        $otherSubscription = Booking::factory()->create([
            'driver_id' => $otherDriver->id,
            'is_recurring' => true,
            'status' => 'completed',
            'driver_earning' => 5000,
        ]);
        $token = $this->login(['create-payments']);

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $driver->id,
                'payment_type' => 'subscription_revenue',
                'amount' => 3000,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('subscription_booking_id');

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $driver->id,
                'payment_type' => 'subscription_revenue',
                'subscription_booking_id' => $otherSubscription->id,
                'amount' => 1000,
            ]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'SUBSCRIPTION_REVENUE_NOT_FOUND');

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $driver->id,
                'payment_type' => 'subscription_revenue',
                'subscription_booking_id' => $subscription->id,
                'amount' => 3000,
            ]))
            ->assertCreated()
            ->assertJsonPath('payment.payment_type', 'subscription_revenue');

        $this->assertDatabaseHas('payments', [
            'driver_id' => $driver->id,
            'subscription_booking_id' => $subscription->id,
            'payment_type' => 'subscription_revenue',
            'amount' => 3000,
        ]);

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $driver->id,
                'payment_type' => 'subscription_revenue',
                'subscription_booking_id' => $subscription->id,
                'amount' => 2001,
            ]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_EXCEEDS_BALANCE');
    }

    public function test_a_contract_payment_carries_its_net_amount_and_respects_the_contract_balance(): void
    {
        $contract = $this->contractedDriver(vehicleTotal: 10_000);
        $this->dailyPayment($contract, 'cancelled');

        $token = $this->login(['create-payments']);

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $contract->driver_id,
                'payment_type' => 'contract',
                'amount' => 10_000,
            ]))
            ->assertCreated()
            ->assertJsonPath('payment.net_amount', 10_000 - 241);

        $this->asBearer($token)
            ->postJson('/api/v1/admin/payments', $this->payload([
                'driver_id' => $contract->driver_id,
                'payment_type' => 'contract',
                'amount' => 1,
            ]))
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_EXCEEDS_BALANCE');
    }

    // ----- Modification ------------------------------------------------------------------

    public function test_editing_a_pending_payment_keeps_its_type_contract_and_status(): void
    {
        // Défaut corrigé : le type n'étant pas dans le formulaire, un paiement de contrat
        // redevenait une commission ; son statut retombait à « en attente » ; et il était
        // rattaché au contrat ACTUEL de l'agent.
        $contract = $this->contractedDriver();
        $payment = $this->dailyPayment($contract);

        $this->asBearer($this->login(['edit-payments']))
            ->putJson("/api/v1/admin/payments/{$payment->id}", [
                'amount' => 5000,
                'payment_method' => 'cash',
                'payment_date' => '2026-09-24',
                'notes' => 'Réglé en partie',
            ])
            ->assertOk()
            ->assertJsonPath('payment.payment_type', 'contract')
            ->assertJsonPath('payment.status', 'pending')
            ->assertJsonPath('payment.net_amount', 5000 - 241);

        $payment->refresh();
        $this->assertSame($contract->id, $payment->driver_contract_id);
        $this->assertSame('cash', $payment->payment_method);
    }

    public function test_only_a_pending_payment_is_edited(): void
    {
        $payment = $this->dailyPayment($this->contractedDriver(), 'completed');

        $this->asBearer($this->login(['edit-payments']))
            ->putJson("/api/v1/admin/payments/{$payment->id}", [
                'amount' => 5000,
                'payment_method' => 'cash',
                'payment_date' => '2026-09-24',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_NOT_EDITABLE');
    }

    // ----- Validation, annulation --------------------------------------------------------

    public function test_validating_a_pending_payment_notifies_the_driver(): void
    {
        $contract = $this->contractedDriver();
        $payment = $this->dailyPayment($contract);

        $this->asBearer($this->login(['edit-payments']))
            ->postJson("/api/v1/admin/payments/{$payment->id}/validate")
            ->assertOk()
            ->assertJsonPath('payment.status', 'completed');

        $this->assertSame(1, Notification::where('user_id', $contract->driver->user_id)->where('title', 'Paiement validé')->count());
    }

    public function test_a_cancelled_payment_is_not_validated(): void
    {
        $payment = $this->dailyPayment($this->contractedDriver(), 'cancelled');

        $this->asBearer($this->login(['edit-payments']))
            ->postJson("/api/v1/admin/payments/{$payment->id}/validate")
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_NOT_PENDING');

        $this->assertSame('cancelled', $payment->fresh()->status);
    }

    public function test_a_validated_payment_is_cancelled_once_and_the_driver_is_told(): void
    {
        $contract = $this->contractedDriver();
        $payment = $this->dailyPayment($contract, 'completed');
        $token = $this->login(['edit-payments']);

        $this->asBearer($token)
            ->postJson("/api/v1/admin/payments/{$payment->id}/cancel")
            ->assertOk()
            ->assertJsonPath('payment.status', 'cancelled');

        $this->asBearer($token)
            ->postJson("/api/v1/admin/payments/{$payment->id}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_ALREADY_CANCELLED');

        $this->assertSame(1, Notification::where('user_id', $contract->driver->user_id)->where('title', 'Paiement annulé')->count());
    }

    // ----- Suppression -------------------------------------------------------------------

    public function test_only_a_pending_payment_is_deleted_and_only_with_delete_payments(): void
    {
        $contract = $this->contractedDriver();
        $pending = $this->dailyPayment($contract);
        $completed = $this->dailyPayment($contract, 'completed');

        $this->asBearer($this->login(['edit-payments']))
            ->deleteJson("/api/v1/admin/payments/{$pending->id}")
            ->assertForbidden();

        $token = $this->login(['delete-payments']);

        $this->asBearer($token)->deleteJson("/api/v1/admin/payments/{$completed->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'PAYMENT_NOT_DELETABLE');

        $this->asBearer($token)->deleteJson("/api/v1/admin/payments/{$pending->id}")->assertNoContent();

        $this->assertDatabaseMissing('payments', ['id' => $pending->id]);
        $this->assertDatabaseHas('payments', ['id' => $completed->id]);
    }
}
