<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Un véhicule des gains du propriétaire ; l'ordre de la liste est celui des montants. */
final class OwnerEarningsVehicleData extends BaseData
{
    public function __construct(
        public string $id,
        public string $vehicleNumber,
    ) {}
}
