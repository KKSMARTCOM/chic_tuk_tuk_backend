<?php

namespace App\Domains\Finance\Domain\Rules;

use Carbon\CarbonImmutable;

/**
 * Le découpage d'une période de gains du propriétaire : les mois qu'elle touche, et le mois qui
 * la précède. Dates `Y-m-d`, bornes comprises.
 */
final class EarningsPeriod
{
    public static function length(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }

    /**
     * Le mois `Y-m` qui précède celui de `from`, quand un contrat courait déjà ce mois-là : la
     * courbe s'ouvre sur lui, sans qu'il compte dans les cumuls. `null` avant le premier contrat
     * (« Depuis le début »).
     */
    public static function leadMonth(string $from, ?string $firstStart): ?string
    {
        if ($firstStart === null) {
            return null;
        }
        $lead = CarbonImmutable::parse($from)->startOfMonth()->subMonth();

        return $firstStart <= $lead->endOfMonth()->toDateString() ? $lead->format('Y-m') : null;
    }

    /** @return list<string> les mois `Y-m` que la période touche, dans l'ordre. */
    public static function monthsTouched(string $from, string $to): array
    {
        $months = [];
        $end = CarbonImmutable::parse($to)->startOfMonth();
        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->lte($end); $m = $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }

        return $months;
    }

    /** @return array{0: string, 1: string} la période de même longueur qui finit la veille de `from`. */
    public static function previousRange(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $days = self::length($from, $to);

        return [$start->subDays($days)->toDateString(), $start->subDay()->toDateString()];
    }
}
