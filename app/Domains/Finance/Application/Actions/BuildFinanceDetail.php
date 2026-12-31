<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\AdminFinanceDetailData;
use App\Domains\Finance\Application\Data\AdminFinanceLineData;
use App\Domains\Finance\Application\Data\AdminFinanceViewData;
use App\Domains\Finance\Application\Data\FinancePointData;
use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Domains\Finance\Domain\Enums\FinanceSeries;
use App\Domains\Finance\Domain\Rules\MonthSpan;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Support\BeninDate;
use App\Shared\Support\Period;

/**
 * Le détail d'un montant du tableau de bord : ce à quoi il se compare, ce qui reste à ce jour, toute
 * la durée pour choisir une période, et la liste.
 */
final class BuildFinanceDetail
{
    public function __construct(
        private readonly ReadFinanceSeries $series,
        private readonly ListFinanceLines $lines,
    ) {}

    public function __invoke(User $viewer, FinanceMeasure $measure, Period $period, string $firstDay): AdminFinanceDetailData
    {
        $lines = ($this->lines)($viewer, $measure, $period);
        $buckets = $measure->isMonthly() ? MonthSpan::buckets($period) : $period->buckets();
        $whole = new Period($firstDay, BeninDate::today());

        $views = [];
        foreach ($measure->views() as $key => $series) {
            $points = $this->points($series, $buckets);
            $views[] = new AdminFinanceViewData($key, round(array_sum(array_column($points, 'amount')), 2), $points);
        }

        return new AdminFinanceDetailData(
            measure: $measure,
            from: $period->from,
            to: $period->to,
            views: $views,
            remaining: $this->remaining($measure, $lines),
            timeline: $this->points($measure->series(), $measure->isMonthly() ? MonthSpan::buckets($whole) : $whole->buckets('week')),
            lines: $lines,
        );
    }

    /**
     * Le reste à ce jour est la somme des lignes : le total et la liste ne peuvent pas se contredire.
     *
     * @param  list<AdminFinanceLineData>  $lines
     */
    private function remaining(FinanceMeasure $measure, array $lines): ?float
    {
        return match ($measure) {
            FinanceMeasure::Rides => null,
            FinanceMeasure::Commissions => round(array_sum(array_column($lines, 'due')), 2),
            default => round(array_sum(array_column($lines, 'amount')), 2),
        };
    }

    /**
     * @param  list<array{start: string, end: string}>  $buckets
     * @return list<FinancePointData>
     */
    private function points(FinanceSeries $series, array $buckets): array
    {
        return FinancePointData::fold($buckets, $this->series->byDay($series, $buckets[0]['start'], end($buckets)['end']));
    }
}
