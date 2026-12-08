<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\ShowVehicleContractSettings;
use App\Domains\Fleet\Application\Actions\UpdateVehicleContractSettings;
use App\Domains\Fleet\Application\Data\UpdateVehicleContractSettingsData;
use App\Domains\Fleet\Application\Data\VehicleContractSettingsData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Les durées et montants des contrats véhicule, réglés par l'administration. */
#[Group('Fleet — Admin')]
final class VehicleContractSettingsController
{
    use GuardsInternalFailures;

    public function show(Request $request, ShowVehicleContractSettings $show): VehicleContractSettingsData
    {
        return $this->guard($request, 'la lecture des réglages des contrats propriétaires',
            'Les réglages des contrats n\'ont pas pu être chargés. Réessayez.', 'CONTRACT_SETTINGS_READ_FAILED',
            fn () => $show());
    }

    public function update(
        Request $request,
        UpdateVehicleContractSettingsData $data,
        UpdateVehicleContractSettings $update,
        ShowVehicleContractSettings $show,
        FleetJournal $journal,
    ): VehicleContractSettingsData {
        return $this->guard($request, 'l\'enregistrement des réglages des contrats propriétaires',
            'Les réglages des contrats n\'ont pas pu être enregistrés. Réessayez.', 'CONTRACT_SETTINGS_UPDATE_FAILED',
            function () use ($data, $update, $show, $journal) {
                $before = $show()->toArray();
                $after = $update($data);
                $journal->contractTermsUpdated($before, $after->toArray());

                return $after;
            });
    }
}
