<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Ce que rapportent tous les tricycles d'un propriétaire sur une période : la courbe mois par
 * mois (paiements validés, net, versé), les cumuls de chaque véhicule et les totaux.
 */
final class OwnerEarningsData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        public bool $statementsVisible,
        /** Le plus ancien début de contrat du propriétaire (`Y-m-d`). */
        public ?string $firstStart,
        /** @var OwnerEarningsVehicleData[] */
        public array $vehicles,
        /** @var OwnerEarningsMonthData[] le mois d'avant la période s'il existe, puis chaque mois touché */
        public array $months,
        public OwnerEarningsTotalsData $totals,
        public OwnerEarningsActivityData $activity,
    ) {}
}
