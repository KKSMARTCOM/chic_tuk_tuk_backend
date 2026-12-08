<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Ce que rapportent tous les tricycles d'un propriétaire sur une période : l'encaissé et le
 * versé par jour, tranche de 7 jours ou mois selon la longueur, le net par mois de fiche.
 */
final class OwnerEarningsData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        #[LiteralTypeScriptType("'day' | 'week' | 'month'")]
        public string $granularity,
        public bool $statementsVisible,
        /** Le plus ancien début de contrat du propriétaire (`Y-m-d`). */
        public ?string $firstStart,
        /** @var OwnerEarningsVehicleData[] */
        public array $vehicles,
        /** @var EarningsBucketData[] */
        public array $collected,
        /** @var EarningsBucketData[]|null */
        public ?array $disbursed,
        /** @var OwnerEarningsMonthData[]|null */
        public ?array $net,
        public OwnerEarningsTotalsData $totals,
        public OwnerEarningsActivityData $activity,
    ) {}
}
