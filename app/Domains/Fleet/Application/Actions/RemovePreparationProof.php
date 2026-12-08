<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use Illuminate\Support\Facades\DB;

/**
 * Retirer la preuve d'une étape, fichier compris (2026-10-20). Rend `false` si l'étape
 * n'en avait pas : le contrôleur ne trace alors rien.
 */
final class RemovePreparationProof
{
    public function __invoke(VehicleContract $contract, VehicleContractPreparationStep $step): bool
    {
        return DB::transaction(function () use ($contract, $step) {
            $contract = VehicleContract::query()->lockForUpdate()->findOrFail($contract->id);
            PreparationSteps::assertEditable($contract);
            $step = VehicleContractPreparationStep::query()->lockForUpdate()->findOrFail($step->id);
            if ($step->proof_path === null) {
                return false;
            }
            PreparationSteps::forgetProof($step);
            $step->save();

            return true;
        });
    }
}
