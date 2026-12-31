<?php

namespace App\Domains\Finance\Application\Data;

use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Shared\Data\BaseData;

/** Ce que montre l'onglet Finances pour un montant. */
final class AdminFinanceDetailData extends BaseData
{
    public function __construct(
        public FinanceMeasure $measure,
        public string $from,
        public string $to,
        /** @var AdminFinanceViewData[] */
        public array $views,
        /** Ce qui reste à encaisser, dû ou à verser à ce jour ; `null` pour les courses. */
        public ?float $remaining,
        /** @var FinancePointData[] le montant sur toute la durée d'activité, par semaine ou par mois */
        public array $timeline,
        /** @var AdminFinanceLineData[] */
        public array $lines,
    ) {}
}
