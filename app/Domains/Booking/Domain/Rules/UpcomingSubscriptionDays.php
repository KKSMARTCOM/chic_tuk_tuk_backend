<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Models\Booking;
use Carbon\Carbon;

/**
 * Les journées d'un abonnement pas encore générées, pour le calendrier de sa fiche
 * (2026-12-17).
 *
 * ⚠️ Elles suivent pas à pas `GenerateNextSubscriptionDay` : la prochaine journée est le
 * lendemain de `next_recurring_date` (la veille à 1 h), puis chaque journée suivante est le
 * prochain jour de circulation. D'abord les journées normales qui restent, puis autant de
 * rattrapages que de trajets dus. Changer l'une sans l'autre ferait annoncer à l'admin des
 * dates que la génération ne créera pas — un test les compare.
 */
final class UpcomingSubscriptionDays
{
    /** @return list<array{date: string, number: int, is_makeup: bool}> */
    public static function for(Booking $parent): array
    {
        if (
            ! $parent->is_subscription_parent
            || $parent->trip_type !== 'go'
            || in_array($parent->status, ['cancelled', 'expired'], true)
            || $parent->subscription_terminated_at
            || ! $parent->next_recurring_date
        ) {
            return [];
        }

        $circulation = $parent->circulation();
        $normal = max(0, (int) $parent->remaining_days - 1);
        // Sans heure de retour, la génération ne rattrape aucun retour dû : la fiche non plus.
        $returnsDue = $parent->round_trip && $parent->return_time ? (int) $parent->makeup_return_count : 0;
        $makeup = max((int) $parent->makeup_go_count, $returnsDue);
        // Le rang suit les dates déjà faites, comme la grille de la fiche : pendant les
        // rattrapages `remaining_days` reste à 1, et la formule seule redonnerait le même
        // numéro à chaque rattrapage.
        $doneDates = Booking::where('parent_booking_id', $parent->id)
            ->pluck('pickup_date')
            ->push($parent->pickup_date)
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique()
            ->count();
        $number = max((int) $parent->days - (int) $parent->remaining_days + 2, $doneDates + 1);

        $days = [];
        $date = Carbon::parse($parent->next_recurring_date)->addDay()->startOfDay();
        for ($i = 0; $i < $normal + $makeup; $i++) {
            if ($i > 0) {
                $date = SubscriptionCalendar::nextAllowedDay($date, $circulation);
                if (! $date) {
                    break;
                }
            }

            $days[] = ['date' => $date->toDateString(), 'number' => $number++, 'is_makeup' => $i >= $normal];
        }

        return $days;
    }
}
