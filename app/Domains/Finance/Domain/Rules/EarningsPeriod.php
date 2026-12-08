<?php

namespace App\Domains\Finance\Domain\Rules;

use Carbon\CarbonImmutable;

/**
 * Le découpage d'une période de gains du propriétaire : en jours jusqu'à 31 jours, en
 * tranches de 7 jours jusqu'à 62 jours, en mois civils au-delà. Dates `Y-m-d`, bornes comprises.
 */
final class EarningsPeriod
{
    public const DAY_LIMIT = 31;

    public const WEEK_LIMIT = 62;

    public static function length(string $from, string $to): int
    {
        return (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }

    public static function granularity(string $from, string $to): string
    {
        $days = self::length($from, $to);

        return match (true) {
            $days <= self::DAY_LIMIT => 'day',
            $days <= self::WEEK_LIMIT => 'week',
            default => 'month',
        };
    }

    /** @return list<array{start: string, end: string}> */
    public static function buckets(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        $buckets = [];

        switch (self::granularity($from, $to)) {
            case 'day':
                for ($d = $start; $d->lte($end); $d = $d->addDay()) {
                    $buckets[] = ['start' => $d->toDateString(), 'end' => $d->toDateString()];
                }
                break;
            case 'week':
                for ($d = $start; $d->lte($end); $d = $d->addDays(7)) {
                    $buckets[] = ['start' => $d->toDateString(), 'end' => $d->addDays(6)->min($end)->toDateString()];
                }
                break;
            default:
                for ($d = $start; $d->lte($end); $d = $d->startOfMonth()->addMonth()) {
                    $buckets[] = ['start' => $d->toDateString(), 'end' => $d->endOfMonth()->min($end)->toDateString()];
                }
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
