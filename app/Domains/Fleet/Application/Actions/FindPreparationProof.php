<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

/** La preuve d'une étape, à condition qu'elle existe et que son fichier soit encore sur le disque : 404 sinon. */
final class FindPreparationProof
{
    public function __invoke(VehicleContractPreparationStep $step): VehicleContractPreparationStep
    {
        if (! $step->proof_path || ! Storage::disk('local')->exists($step->proof_path)) {
            throw (new ModelNotFoundException)->setModel(VehicleContractPreparationStep::class);
        }

        return $step;
    }
}
