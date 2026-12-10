<?php

namespace Tests\Feature\Finance;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DriverFinanceApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: string} */
    private function loginDriver(): array
    {
        $user = User::factory()->profil(Profil::Driver)->create([
            'password' => Hash::make('bon-mot-de-passe'),
        ]);
        $driver = Driver::factory()->create(['user_id' => $user->id]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');

        return [$driver, $token];
    }

    public function test_returns_only_the_agents_own_earnings_and_payment_history(): void
    {
        [$driver, $token] = $this->loginDriver();
        $single = Booking::factory()->completed($driver)->create(['driver_earning' => 750]);
        $subscription = Booking::factory()
            ->subscriptionParent()
            ->linkedToSubscriptionDriver($driver)
            ->create(['driver_id' => $driver->id, 'status' => 'completed', 'driver_earning' => 1000]);
        Booking::factory()
            ->subscriptionChild($subscription)
            ->linkedToSubscriptionDriver($driver)
            ->create(['driver_id' => $driver->id, 'status' => 'completed', 'driver_earning' => 500]);

        Commission::create([
            'driver_id' => $driver->id,
            'booking_id' => $single->id,
            'amount' => 600,
            'date' => now()->toDateString(),
            'status' => 'active',
        ]);
        Commission::create([
            'driver_id' => $driver->id,
            'booking_id' => Booking::factory()->completed($driver)->create(['driver_earning' => 0])->id,
            'amount' => 100,
            'date' => now()->toDateString(),
            'status' => 'cancelled',
        ]);

        Payment::factory()->create([
            'driver_id' => $driver->id,
            'payment_type' => 'commission',
            'amount' => 200,
        ]);
        Payment::factory()->status('cancelled')->create([
            'driver_id' => $driver->id,
            'payment_type' => 'commission',
            'amount' => 300,
        ]);
        Payment::factory()->create([
            'driver_id' => $driver->id,
            'payment_type' => 'subscription_revenue',
            'subscription_booking_id' => $subscription->id,
            'amount' => 400,
        ]);
        Payment::factory()->create([
            'driver_id' => $driver->id,
            'payment_type' => 'subscription_revenue',
            'amount' => 100,
        ]);

        $otherDriver = Driver::factory()->create();
        $otherBooking = Booking::factory()->completed($otherDriver)->create(['driver_earning' => 9000]);
        Payment::factory()->create([
            'driver_id' => $otherDriver->id,
            'payment_type' => 'commission',
            'amount' => 8000,
            'reference_number' => 'OTHER-AGENT-ONLY',
        ]);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/driver/finance')
            ->assertOk()
            ->assertJsonPath('unique_booking_earnings', 750)
            ->assertJsonPath('commission_due', 600)
            ->assertJsonPath('commission_paid', 200)
            ->assertJsonPath('commission_balance', 400)
            ->assertJsonPath('subscription_due', 1500)
            ->assertJsonPath('subscription_paid', 500)
            ->assertJsonPath('subscription_balance', 1000)
            ->assertJsonPath('unallocated_subscription_paid', 100)
            ->assertJsonPath('subscriptions.0.subscription_id', $subscription->id)
            ->assertJsonPath('subscriptions.0.amount', 1500)
            ->assertJsonPath('subscriptions.0.paid', 400)
            ->assertJsonPath('subscriptions.0.balance_due', 1100)
            ->assertJsonPath('payment_history.total', 3);

        $paymentHistory = collect($response->json('payment_history.data'));
        $this->assertContains('subscription_revenue', $paymentHistory->pluck('payment_type'));
        $this->assertContains($subscription->booking_number, $paymentHistory->pluck('subscription_booking_number'));
        $content = $response->getContent();
        $this->assertStringNotContainsString('OTHER-AGENT-ONLY', $content);
        $this->assertStringNotContainsString($otherBooking->booking_number, $content);
    }

    public function test_missing_driver_profile_returns_a_clear_conflict(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create([
            'password' => Hash::make('bon-mot-de-passe'),
        ]);
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/driver/finance')
            ->assertStatus(409)
            ->assertJsonPath('code', 'DRIVER_PROFILE_MISSING');
    }
}
