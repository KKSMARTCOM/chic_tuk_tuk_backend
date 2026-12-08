<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Les jours des mois touchés par la période, tous véhicules. */
final class OwnerEarningsActivityData extends BaseData
{
    public function __construct(
        public int $countedDays,
        public int $agentLeaveDays,
        public int $immobilizationDays,
    ) {}
}
