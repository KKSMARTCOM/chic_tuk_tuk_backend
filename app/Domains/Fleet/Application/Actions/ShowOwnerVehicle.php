<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Application\Data\OwnerVehicleDetailData;

/** La fiche d'un véhicule, vue de son propriétaire. */
final class ShowOwnerVehicle
{
    public function __construct(private readonly FindOwnedVehicle $owned) {}

    public function __invoke(string $ownerId, string $vehicleId): OwnerVehicleDetailData
    {
        $vehicle = ($this->owned)($ownerId, $vehicleId);
        $vehicle->load(['activeVehicleContract', 'liveVehicleContract.preparationSteps', 'settledVehicleContract', 'activePause']);

        return OwnerVehicleDetailData::fromModel($vehicle);
    }
}
