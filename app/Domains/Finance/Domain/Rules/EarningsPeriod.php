<?php

namespace App\Domains\Finance\Domain\Rules;

use Carbon\CarbonImmutable;

/**
 * Le découpage d'une période de gains du propriétaire : un seau par jour, quelle que soit la
 * longueur, pour que la courbe garde chaque pic. Dates `Y-m-d`, bornes comprises.
 */
final class EarningsPeriod
{
    public static function length(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }

    /** @return list<array{start: string, end: string}> */
    public static function buckets(string $from, string $to): array
    {
        $end = CarbonImmutable::parse($to);
        $buckets = [];
        for ($d = CarbonImmutable::parse($from); $d->lte($end); $d = $d->addDay()) {
            $buckets[] = ['start' => $d->toDateString(), 'end' => $d->toDateString()];
        }

        return $buckets;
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
