<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Notification\Application\PushSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Le renouvellement d'un abonnement achevé depuis l'administration (2026-12-18) : qui peut l'être,
 * ce que la reconduction reprend, et la route.
 */
class RenewSubscriptionTest extends TestCase
{
    use BuildsSubscriptions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(PushSender::class)->shouldIgnoreMissing();
    }

    /** Un abonnement de 3 jours dont les trois journées sont faites. */
    private function finished(array $overrides = []): Booking
    {
        $driver = $this->makeDriver();
        $parent = $this->makeParent(array_merge([
            'status' => 'completed', 'remaining_days' => 1, 'next_recurring_date' => null,
            'driver_id' => $driver->id, 'subscription_driver_id' => $driver->id,
        ], $overrides));
        $this->makeChild($parent, ['status' => 'completed', 'pickup_date' => '2026-09-29']);
        $this->makeChild($parent, ['status' => 'completed', 'pickup_date' => '2026-09-30']);

        return $parent->refresh();
    }

    public function test_a_finished_subscription_is_renewable(): void
    {
        $this->assertTrue(BookingLifecycle::canRenewSubscription($this->finished()));
    }

    public function test_a_terminated_subscription_is_renewable(): void
    {
        $parent = $this->finished(['remaining_days' => 0, 'subscription_terminated_at' => now()]);

        $this->assertTrue(BookingLifecycle::canRenewSubscription($parent));
    }

    public function test_a_missed_first_day_still_allows_renewal(): void
    {
        $this->assertTrue(BookingLifecycle::canRenewSubscription($this->finished(['status' => 'missed'])));
    }

    public function test_a_running_subscription_is_not_renewable(): void
    {
        $this->assertFalse(BookingLifecycle::canRenewSubscription($this->finished(['remaining_days' => 5])));
    }

    public function test_a_pending_child_blocks_renewal(): void
    {
        $parent = $this->finished();
        $this->makeChild($parent, ['status' => 'pending', 'pickup_date' => '2026-10-01']);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($parent->refresh()));
    }

    public function test_a_cancelled_parent_is_not_renewable(): void
    {
        $this->assertFalse(BookingLifecycle::canRenewSubscription($this->finished(['status' => 'cancelled'])));
    }

    public function test_a_single_ride_is_not_renewable(): void
    {
        $ride = $this->makeParent(['status' => 'completed', 'is_recurring' => false, 'days' => 1, 'remaining_days' => 0, 'week_days' => null]);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($ride));
    }

    public function test_an_already_renewed_subscription_is_not_renewable(): void
    {
        $parent = $this->finished();
        $this->makeParent(['renewed_from_id' => $parent->id]);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($parent->refresh()));
        $this->assertSame($parent->id, $parent->renewal->renewedFrom->id);
    }
}
