<?php

namespace App\Domains\Workforce\Application\Data;

use App\Shared\Data\BaseData;

/** Les agents du tableau de bord, et la période lue. */
final class AdminDashboardDriversData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        /** @var AdminDashboardDriverData[] */
        public array $drivers,
    ) {}
}
