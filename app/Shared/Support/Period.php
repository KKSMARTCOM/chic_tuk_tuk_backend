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
     * Les tranches de la période, dans l'ordre. Les semaines comptent sept jours jusqu'au dernier jour,
     * sinon la courbe plongerait à la fin. Les jours en trop vont au début : jusqu'à trois, avec la
     * première semaine ; au-delà, ils en font une à eux seuls. Elle compte donc de 4 à 10 jours.
     *
     * @return list<array{start: string, end: string}>
     */
    public function buckets(?string $granularity = null): array
    {
        $step = ($granularity ?? $this->granularity()) === 'day' ? 1 : 7;
        $count = max(1, (int) round($this->length() / $step));
        $start = CarbonImmutable::parse($this->from);
        $end = CarbonImmutable::parse($this->to);

        $buckets = [];
        for ($left = $count - 1; $left >= 0; $left--) {
            $last = $end->subDays($left * $step);
            $buckets[] = ['start' => $start->toDateString(), 'end' => $last->toDateString()];
            $start = $last->addDay();
        }

        return $buckets;
    }
}
