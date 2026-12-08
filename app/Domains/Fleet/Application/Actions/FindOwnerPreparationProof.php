<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * La preuve d'une étape, tant que le véhicule est en préparation (2026-10-20).
 * Après la mise en service, la frise a disparu : 404, comme le véhicule d'autrui.
 */
final class FindOwnerPreparationProof
{
    public function __construct(
        private readonly FindOwnedVehicle $owned,
        private readonly FindPreparationProof $proof,
    ) {}

    public function __invoke(string $ownerId, string $vehicleId, string $stepId): VehicleContractPreparationStep
    {
        $contract = ($this->owned)($ownerId, $vehicleId)->liveVehicleContract;
        $step = $contract?->status === 'pending'
            ? $contract->preparationSteps()->whereKey($stepId)->first()
            : null;
        if (! $step) {
            throw (new ModelNotFoundException)->setModel(VehicleContractPreparationStep::class);
        }

        return ($this->proof)($step);
    }
}
