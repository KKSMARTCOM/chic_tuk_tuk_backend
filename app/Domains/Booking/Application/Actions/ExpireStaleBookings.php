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
        $expiredBookings = Booking::query()
            // Un retour que le client n'a pas confirmé expire avec son aller, plus bas.
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($q) => $q->where('status', 'awaiting_client')->whereNull('parent_booking_id')))
            ->whereRaw('(pickup_date::date + pickup_time::time) < ?', [Carbon::now()->subHours(24)])
            ->whereNull('expired_at')
            ->get();

        $unconfirmed = $expiredBookings->where('status', 'awaiting_client')->modelKeys();
        $expiredBookings = $expiredBookings->concat(
            Booking::whereIn('parent_booking_id', $unconfirmed)->where('status', 'awaiting_client')->get()
        );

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
