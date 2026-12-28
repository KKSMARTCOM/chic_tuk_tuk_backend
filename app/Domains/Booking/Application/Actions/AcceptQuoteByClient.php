<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Notifications\BookingNotifications;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Le client a accepté le devis (2026-12-28) : la réservation et son retour passent « En attente »,
 * et partent aux agents comme une réservation qu'on vient de créer.
 *
 * La ligne est verrouillée : un double clic ne notifie qu'une fois.
 */
final class AcceptQuoteByClient
{
    public function __construct(private readonly BookingNotifications $notifications) {}

    public function __invoke(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);

            if ($booking->status !== 'awaiting_client' || $booking->parent_booking_id) {
                throw new ApiException(409, 'BOOKING_NOT_AWAITING_CLIENT', 'Cette réservation n\'attend pas l\'accord du client.');
            }

            // `pickup_date` et `pickup_time` sont une heure du Bénin.
            if (Carbon::parse($booking->pickup_date_time, 'Africa/Porto-Novo')->isPast()) {
                throw new ApiException(409, 'BOOKING_DATE_PASSED', 'La date de départ est passée : modifiez-la d\'abord.');
            }

            $booking->update(['status' => 'pending']);
            Booking::where('parent_booking_id', $booking->id)
                ->where('status', 'awaiting_client')
                ->update(['status' => 'pending']);

            $this->notifications->bookingCreated($booking);

            return $booking->refresh();
        });
    }
}
