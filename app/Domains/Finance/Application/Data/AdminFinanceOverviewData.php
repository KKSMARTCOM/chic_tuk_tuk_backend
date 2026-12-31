<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Les montants du tableau de bord que l'administrateur a le droit de voir, sur une période. */
final class AdminFinanceOverviewData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        /** Le premier jour d'activité (`Y-m-d`), d'où part une période sans début. */
        public string $firstDay,
        /** @var AdminFinanceMeasureData[] */
        public array $measures,
    ) {}
}
