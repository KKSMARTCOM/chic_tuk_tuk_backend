<?php

namespace App\Shared\Support;

use Carbon\CarbonImmutable;

/**
 * Une période de jours `Y-m-d`, bornes comprises, et son découpage en tranches : un point par
 * jour tant que la courbe reste lisible, un point par semaine au-delà.
 */
final readonly class Period
{
    private const MAX_DAILY_POINTS = 45;

    public function __construct(public string $from, public string $to) {}

    public function length(): int
    {
        return (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
    }

    /** @return 'day'|'week' */
    public function granularity(): string
    {
        return $this->length() <= self::MAX_DAILY_POINTS ? 'day' : 'week';
    }

    /**
     * Les tranches de la période, dans l'ordre. Une semaine compte sept jours à partir du premier
     * jour, quel qu'il soit ; la dernière s'arrête à la fin de la période.
     *
     * @return list<array{start: string, end: string}>
     */
    public function buckets(?string $granularity = null): array
    {
        $step = ($granularity ?? $this->granularity()) === 'day' ? 1 : 7;
        $end = CarbonImmutable::parse($this->to);

        $buckets = [];
        for ($start = CarbonImmutable::parse($this->from); $start->lte($end); $start = $start->addDays($step)) {
            $buckets[] = ['start' => $start->toDateString(), 'end' => $start->addDays($step - 1)->min($end)->toDateString()];
        }

        return $buckets;
    }
}
