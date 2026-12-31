<?php

namespace App\Domains\Finance\Domain\Rules;

use App\Shared\Support\Period;
use Carbon\CarbonImmutable;

/** Les mois entiers que touche une période : la lecture des versements. */
final class MonthSpan
{
    /** @return list<array{start: string, end: string}> */
    public static function buckets(Period $period): array
    {
        return array_map(fn (string $month) => [
            'start' => $month.'-01',
            'end' => CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString(),
        ], EarningsPeriod::monthsTouched($period->from, $period->to));
    }

    /** Le même nombre de mois entiers, juste avant. */
    public static function before(Period $period): Period
    {
        $start = CarbonImmutable::parse($period->from)->startOfMonth();
        $months = count(EarningsPeriod::monthsTouched($period->from, $period->to));

        return new Period($start->subMonths($months)->toDateString(), $start->subDay()->toDateString());
    }
}
