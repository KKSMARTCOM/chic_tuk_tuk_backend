<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Notifications\BookingNotifications;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

/**
 * Qui est prévenu des réservations, sorti du `Notifier` mot pour mot (2026-12).
 */
class BookingNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_nouvelle_reservation_previent_les_agents_et_les_admins(): void
    {
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        $agent = User::factory()->profil(Profil::Driver)->create(['is_active' => true]);
        $admin = User::factory()->profil(Profil::Admin)->create(['is_active' => true]);
        $booking = Booking::factory()->create();

        app(BookingNotifications::class)->bookingCreated($booking);

        $toAgent = Notification::where('user_id', $agent->id)->sole();
        $this->assertSame('Nouvelle réservation disponible', $toAgent->title);
        $this->assertSame(Notification::KIND_BOOKING_AVAILABLE, $toAgent->data['kind']);
        $this->assertSame($booking->id, $toAgent->data['booking_id']);

        $this->assertSame('Nouvelle réservation', Notification::where('user_id', $admin->id)->sole()->title);
    }
}
