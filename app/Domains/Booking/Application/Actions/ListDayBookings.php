<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\AdminDayBookingData;
use App\Domains\Booking\Application\Data\Concerns\MapsBookingSchedule;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Data\NamedLinkData;

/**
 * Les départs d'un jour, par heure : les courses annulées et expirées n'en sont plus.
 */
final class ListDayBookings
{
    use MapsBookingSchedule;

    /**
     * @param  string  $day  `Y-m-d`
     * @return list<AdminDayBookingData>
     */
    public function __invoke(User $viewer, string $day): array
    {
        $canEdit = $viewer->can('edit-bookings');
        $canOpenDriver = $viewer->can('view-drivers');

        return Booking::query()
            ->with(['user:id,name', 'driver.user:id,name', 'parentBooking:id,is_recurring'])
            ->where('pickup_date', $day)->whereNotIn('status', ['cancelled', 'expired'])
            ->orderBy('pickup_time')->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (Booking $booking) => new AdminDayBookingData(
                id: $booking->id,
                bookingNumber: $booking->booking_number,
                pickupAt: self::pickupAt($booking),
                from: $booking->from_location,
                to: $booking->to_location,
                client: $booking->client_name ?? $booking->user?->name,
                driver: $booking->driver ? new NamedLinkData($canOpenDriver ? $booking->driver_id : null, $booking->driver->user->name ?? '—') : null,
                status: $booking->status,
                subscription: $booking->is_subscription_parent || $booking->is_subscription_child,
                canAssign: $canEdit && BookingLifecycle::canAssignDriver($booking),
            ))->all();
    }
}
