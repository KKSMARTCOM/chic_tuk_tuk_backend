<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\Booking;
use Carbon\Carbon;

/**
 * Expire les courses en attente dépassées de 24 h (commande) — ex-
 * `BookingService::markExpiredBookings()`, déplacé sans changement le 2026-09-27.
 */
final class ExpireStaleBookings
{
    public function __construct(
        private readonly RecordMissedChild $recordMissedChild,
        private readonly BookingJournal $journal,
    ) {}

    public function __invoke(): int
    {
        $expiredBookings = Booking::whereIn('status', ['pending', 'awaiting_client'])
            ->whereRaw('(pickup_date::date + pickup_time::time) < ?', [Carbon::now()->subHours(24)])
            ->whereNull('expired_at')
            ->get();

        foreach ($expiredBookings as $booking) {
            // Jamais confirmé par le client, le retour d'un abonnement n'est pas une journée manquée.
            if ($booking->status === 'pending' && $booking->is_subscription_child) {
                ($this->recordMissedChild)($booking->id);

                continue;
            }

            $booking->update([
                'status' => 'expired',
                'expired_at' => Carbon::now(),
            ]);
            $this->journal->bookingExpired($booking);
        }

        return $expiredBookings->count();
    }
}
