<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Un point d'une courbe : le montant d'un jour, d'une semaine ou d'un mois, bornes comprises. */
final class FinancePointData extends BaseData
{
    public function __construct(
        public string $start,
        public string $end,
        public float $amount,
    ) {}

    /**
     * Range des montants par jour dans des tranches qui se suivent.
     *
     * @param  list<array{start: string, end: string}>  $buckets
     * @param  array<string, float>  $byDay
     * @return list<self>
     */
    public static function fold(array $buckets, array $byDay): array
    {
        $amounts = array_fill(0, count($buckets), 0.0);
        $i = 0;
        foreach ($byDay as $day => $amount) {
            while ($day > $buckets[$i]['end']) {
                $i++;
            }
            $amounts[$i] += $amount;
        }

        return array_map(
            fn (array $bucket, float $amount) => new self($bucket['start'], $bucket['end'], round($amount, 2)),
            $buckets, $amounts,
        );
    }
}
