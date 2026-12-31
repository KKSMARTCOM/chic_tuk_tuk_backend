<?php

namespace App\Domains\Booking\Domain\Rules;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les états de la liste des réservations. Ils se lisent chacun pour soi : une course sans agent est
 * aussi à venir.
 */
final class BookingListState
{
    /** Les états qui se lisent du départ le plus proche au plus lointain. */
    public const AHEAD = ['upcoming', 'unassigned', 'awaiting_client'];

    /** @return array<string, Closure(Builder): mixed> */
    public static function all(): array
    {
        return [
            // Une course dont l'heure est passée y reste tant que personne ne l'a close.
            'upcoming' => fn (Builder $q) => $q->whereIn('bookings.status', ['pending', 'confirmed', 'in_progress']),
            'unassigned' => fn (Builder $q) => BookingLifecycle::assignable($q),
            // Le retour attend avec son aller.
            'awaiting_client' => fn (Builder $q) => $q->where('bookings.status', 'awaiting_client')->whereNull('bookings.parent_booking_id'),
            'completed' => fn (Builder $q) => $q->where('bookings.status', 'completed'),
            'not_done' => fn (Builder $q) => $q->whereIn('bookings.status', ['cancelled', 'expired', 'missed']),
        ];
    }
}
