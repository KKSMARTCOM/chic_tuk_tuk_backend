<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Models\Booking;
use Carbon\Carbon;

/**
 * La fin d'une réservation, course simple ou abonnement : les purges de fichiers comptent leurs
 * 3 mois à partir d'elle.
 *
 * Terminée = ni la réservation ni ses courses ne sont à venir ou en cours, et il ne reste ni jour
 * à générer ni trajet à rattraper. Fin = la plus tardive de la fin prévue, de la dernière
 * course et de l'annulation. Résilié ou annulé (décidé le 2026-10-15), la fin prévue ne compte
 * plus : fin = la plus tardive de la résiliation et de la dernière course non annulée.
 */
final class BookingEnd
{
    /** La fin de la réservation, ou `null` si elle n'est pas terminée. */
    public static function of(?Booking $parent): ?Carbon
    {
        if (! $parent) {
            return null;
        }

        $open = ['awaiting_client', 'pending', 'confirmed', 'in_progress'];
        $stillRunning = in_array($parent->status, $open, true)
            || BookingLifecycle::isRunningSubscription($parent)
            || Booking::query()->where('parent_booking_id', $parent->id)->whereIn('status', $open)->exists();
        if ($stillRunning) {
            return null;
        }

        $stoppedAt = $parent->subscription_terminated_at ?? ($parent->status === 'cancelled' ? $parent->cancelled_at : null);
        if ($stoppedAt) {
            $lastRide = Booking::query()->where('parent_booking_id', $parent->id)->where('status', '!=', 'cancelled')->max('pickup_date');

            return collect([$stoppedAt, $lastRide, $parent->status === 'cancelled' ? null : $parent->pickup_date])
                ->filter()
                ->map(fn ($date) => Carbon::parse($date))
                ->max();
        }

        $lastRide = Booking::query()->where('parent_booking_id', $parent->id)->max('pickup_date');

        return collect([$parent->subscription_end_date, $lastRide, $parent->pickup_date, $parent->cancelled_at])
            ->filter()
            ->map(fn ($date) => Carbon::parse($date))
            ->max();
    }
}
