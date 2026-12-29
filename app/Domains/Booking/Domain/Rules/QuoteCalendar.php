<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Models\Booking;
use Carbon\CarbonImmutable;

/**
 * Le calendrier de passage d'un abonnement, joint à son devis (2026-12-29) : ses journées mois par
 * mois, en semaines du lundi au dimanche.
 *
 * Il va jusqu'à la date de fin ENREGISTRÉE, celle qu'annonce le devis : allongée par des
 * rattrapages, elle donne des journées au-delà du nombre vendu.
 */
final class QuoteCalendar
{
    /**
     * `null` pour une course simple.
     *
     * @return array{summary: string, makeup: bool, months: list<array{name: string, weeks: list<list<array{date: string, day: int, label: ?string}|null>>}>}|null
     */
    public static function for(Booking $booking): ?array
    {
        if (! $booking->is_recurring) {
            return null;
        }

        $start = CarbonImmutable::parse($booking->pickup_date)->startOfDay();
        $days = max(1, (int) $booking->days);
        $labels = self::labels($booking, $start, $days);
        $end = CarbonImmutable::parse(array_key_last($labels));

        $months = [];
        for ($month = $start->startOfMonth(); $month->lte($end); $month = $month->addMonth()) {
            $months[] = ['name' => ucfirst($month->locale('fr')->isoFormat('MMMM YYYY')), 'weeks' => self::weeks($month, $labels)];
        }

        return [
            'summary' => "{$days} journées, du {$start->format('d/m/Y')} au {$end->format('d/m/Y')}",
            'makeup' => count($labels) > $days,
            'months' => $months,
        ];
    }

    /** @return non-empty-array<string, string> « date => J1 », dans l'ordre. */
    private static function labels(Booking $booking, CarbonImmutable $start, int $days): array
    {
        $circulation = $booking->circulation();
        $end = $booking->subscription_end_date?->toDateString() ?? '';

        $labels = [$start->toDateString() => 'J1'];
        for ($date = $start->addDay(); count($labels) < $days || $date->toDateString() <= $end; $date = $date->addDay()) {
            if ($circulation->contains($date->toMutable())) {
                $rank = count($labels) + 1;
                $labels[$date->toDateString()] = $rank > $days ? 'Rattr.' : "J{$rank}";
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<list<array{date: string, day: int, label: ?string}|null>>
     */
    private static function weeks(CarbonImmutable $month, array $labels): array
    {
        $cells = array_fill(0, $month->dayOfWeekIso - 1, null);
        for ($day = $month; $day->isSameMonth($month); $day = $day->addDay()) {
            $date = $day->toDateString();
            $cells[] = ['date' => $date, 'day' => $day->day, 'label' => $labels[$date] ?? null];
        }

        return array_map(fn ($week) => array_pad($week, 7, null), array_chunk($cells, 7));
    }
}
