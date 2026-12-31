<?php

namespace App\Domains\Fleet\Application\Data;

use App\Shared\Data\BaseData;

/** Les étapes de préparation d'un véhicule en attente de mise en service. */
final class AdminDashboardPreparationData extends BaseData
{
    public function __construct(
        public int $done,
        public int $total,
    ) {}
}
