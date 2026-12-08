<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Application\Data\OwnerVehiclePausesData;

/** Les pauses d'un véhicule, vues de son propriétaire. */
final class ShowOwnerVehiclePauses
{
    public function __construct(private readonly FindOwnedVehicle $owned) {}

    public function __invoke(string $ownerId, string $vehicleId): OwnerVehiclePausesData
    {
        $vehicle = ($this->owned)($ownerId, $vehicleId);
        $vehicle->load(['pauses', 'driverContracts.leaveRequests', 'activeVehicleContract', 'liveVehicleContract.preparationSteps', 'settledVehicleContract']);

        return OwnerVehiclePausesData::fromModel($vehicle);
    }
}
