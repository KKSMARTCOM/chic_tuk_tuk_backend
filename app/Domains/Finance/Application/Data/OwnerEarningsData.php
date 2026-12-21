<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Ce que rapportent tous les tricycles d'un propriétaire sur une période : les paiements validés
 * jour par jour, les cumuls de chaque véhicule et les totaux.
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
        /** @var EarningsBucketData[] */
        public array $collected,
        public OwnerEarningsTotalsData $totals,
        public OwnerEarningsActivityData $activity,
    ) {}
}
