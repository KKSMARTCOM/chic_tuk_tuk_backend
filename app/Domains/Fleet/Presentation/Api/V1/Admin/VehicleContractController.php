<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\CreateVehicleContract;
use App\Domains\Fleet\Application\Actions\DeleteVehicleContract;
use App\Domains\Fleet\Application\Actions\ListVehicleContracts;
use App\Domains\Fleet\Application\Actions\SettleVehicleContract;
use App\Domains\Fleet\Application\Actions\ShowVehicleContractDefaults;
use App\Domains\Fleet\Application\Actions\ShowVehicleContractDetail;
use App\Domains\Fleet\Application\Actions\UpdateInvestedAmount;
use App\Domains\Fleet\Application\Actions\UpdateVehicleContract;
use App\Domains\Fleet\Application\Data\AdminVehicleContractDetailData;
use App\Domains\Fleet\Application\Data\AdminVehicleContractPageData;
use App\Domains\Fleet\Application\Data\CreateVehicleContractData;
use App\Domains\Fleet\Application\Data\UpdateInvestedAmountData;
use App\Domains\Fleet\Application\Data\UpdateVehicleContractData;
use App\Domains\Fleet\Application\Data\VehicleContractDefaultsData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les contrats propriétaire-véhicule, vus de l'administration — ex-Admin\VehicleContractController.
 *
 * Les écritures renvoient la fiche du contrat à jour.
 */
#[Group('Fleet — Admin')]
final class VehicleContractController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FleetJournal`. */
    public function __construct(private readonly FleetJournal $journal) {}

    public function index(Request $request, ListVehicleContracts $list): AdminVehicleContractPageData
    {
        return $this->guard($request, 'la liste des contrats propriétaires',
            'La liste des contrats n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLE_CONTRACTS_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $contractId, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, 'la fiche du contrat propriétaire',
            'La fiche de ce contrat n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLE_CONTRACT_FAILED',
            fn () => $show($contractId));
    }

    #[Created]
    public function store(
        Request $request,
        CreateVehicleContractData $data,
        CreateVehicleContract $create,
        ShowVehicleContractDetail $show,
    ): AdminVehicleContractDetailData {
        return $this->guard($request, 'la création du contrat propriétaire', 'Ce contrat n\'a pas pu être créé.', 'VEHICLE_CONTRACT_CREATE_FAILED',
            function () use ($data, $create, $show) {
                $contract = $create($data);
                $this->journal->vehicleContractCreated($contract->load('vehicle'));

                return $show($contract->id)->created();
            });
    }

    public function update(
        Request $request,
        string $contractId,
        UpdateVehicleContractData $data,
        UpdateVehicleContract $update,
        ShowVehicleContractDetail $show,
    ): AdminVehicleContractDetailData {
        return $this->guard($request, 'la modification du contrat propriétaire', 'Ce contrat n\'a pas pu être modifié.', 'VEHICLE_CONTRACT_UPDATE_FAILED',
            function () use ($contractId, $data, $update, $show) {
                $contract = $update(VehicleContract::findOrFail($contractId), $data);
                $this->journal->vehicleContractUpdated($contract->load('vehicle'));

                return $show($contractId);
            });
    }

    public function updateInvestedAmount(
        Request $request,
        string $contractId,
        UpdateInvestedAmountData $data,
        UpdateInvestedAmount $update,
        ShowVehicleContractDetail $show,
    ): AdminVehicleContractDetailData {
        return $this->guard($request, 'la correction du montant investi', 'Le montant investi n\'a pas pu être corrigé.', 'VEHICLE_CONTRACT_INVESTED_AMOUNT_FAILED',
            function () use ($contractId, $data, $update, $show) {
                $contract = VehicleContract::findOrFail($contractId);
                [$previous, $amount] = $update($contract, $data->investedAmount);
                $this->journal->vehicleContractInvestedAmountUpdated($contract, $previous, $amount);

                return $show($contractId);
            });
    }

    public function settle(Request $request, string $contractId, SettleVehicleContract $settle, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, 'le solde du contrat propriétaire', 'Ce contrat n\'a pas pu être soldé.', 'VEHICLE_CONTRACT_SETTLE_FAILED',
            function () use ($contractId, $settle, $show) {
                $settle(VehicleContract::findOrFail($contractId));

                return $show($contractId);
            });
    }

    #[NoContent]
    public function destroy(Request $request, string $contractId, DeleteVehicleContract $delete): Response
    {
        return $this->guard($request, 'la suppression du contrat propriétaire', 'Ce contrat n\'a pas pu être supprimé.', 'VEHICLE_CONTRACT_DELETE_FAILED',
            function () use ($contractId, $delete) {
                $contract = VehicleContract::with('vehicle')->findOrFail($contractId);
                $delete($contract);
                $this->journal->vehicleContractDeleted($contract->id, $contract->vehicle);

                return response()->noContent();
            });
    }

    public function defaults(Request $request, ShowVehicleContractDefaults $show): VehicleContractDefaultsData
    {
        return $this->guard($request, 'les valeurs par défaut des contrats propriétaires',
            'Les valeurs par défaut du contrat n\'ont pas pu être chargées. Réessayez.', 'VEHICLE_CONTRACT_DEFAULTS_FAILED',
            fn () => $show());
    }
}
