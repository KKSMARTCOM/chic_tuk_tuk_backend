<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\AdminFinanceMeasureData;
use App\Domains\Finance\Application\Data\AdminFinanceOverviewData;
use App\Domains\Finance\Application\Data\FinancePointData;
use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Domains\Finance\Domain\Rules\MonthSpan;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Support\Period;

/**
 * Les quatre montants du tableau de bord sur une période, chacun avec sa courbe et la période
 * d'avant. Un montant que l'administrateur n'a pas le droit de voir n'est ni lu ni rendu.
 */
final class BuildFinanceOverview
{
    public function __construct(private readonly ReadFinanceSeries $series) {}

    public function __invoke(User $viewer, Period $period, ?Period $previous, string $firstDay): AdminFinanceOverviewData
    {
        $measures = array_filter(FinanceMeasure::cases(), fn (FinanceMeasure $measure) => $measure->allowedFor($viewer));

        return new AdminFinanceOverviewData($period->from, $period->to, $firstDay, array_values(array_map(
            fn (FinanceMeasure $measure) => $this->measure($measure, $period, $previous, $firstDay),
            $measures,
        )));
    }

    private function measure(FinanceMeasure $measure, Period $period, ?Period $previous, string $firstDay): AdminFinanceMeasureData
    {
        $buckets = $measure->isMonthly() ? MonthSpan::buckets($period) : $period->buckets();
        $byDay = $this->series->byDay($measure->series(), $buckets[0]['start'], end($buckets)['end']);

        return new AdminFinanceMeasureData(
            key: $measure,
            total: round(array_sum($byDay), 2),
            previous: $previous === null ? null : $this->previous($measure, $period, $previous, $firstDay),
            granularity: $measure->isMonthly() ? 'month' : $period->granularity(),
            points: FinancePointData::fold($buckets, $byDay),
        );
    }

    /** `null` si la période d'avant commence avant l'activité : une période entamée fausserait la comparaison. */
    private function previous(FinanceMeasure $measure, Period $period, Period $previous, string $firstDay): ?float
    {
        if ($measure->isMonthly()) {
            $previous = MonthSpan::before($period);
            $firstDay = substr($firstDay, 0, 7).'-01';
        }

        return $previous->from < $firstDay ? null : $this->series->total($measure->series(), $previous->from, $previous->to);
    }
}
