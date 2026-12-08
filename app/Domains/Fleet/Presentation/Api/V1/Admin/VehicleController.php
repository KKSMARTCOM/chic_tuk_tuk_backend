<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\CreateVehicle;
use App\Domains\Fleet\Application\Actions\DeleteVehicle;
use App\Domains\Fleet\Application\Actions\ListVehicles;
use App\Domains\Fleet\Application\Actions\ShowVehicleDetail;
use App\Domains\Fleet\Application\Actions\UpdateVehicle;
use App\Domains\Fleet\Application\Data\AdminVehicleDetailData;
use App\Domains\Fleet\Application\Data\AdminVehiclePageData;
use App\Domains\Fleet\Application\Data\SaveVehicleData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les véhicules, vus de l'administration — ex-Admin\VehicleController.
 *
 * Les écritures qui touchent un véhicule renvoient sa fiche à jour, que l'écran affiche telle
 * quelle.
 */
#[Group('Fleet — Admin')]
final class VehicleController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FleetJournal`. */
    public function __construct(private readonly FleetJournal $journal) {}

    /**
     * La liste des véhicules, paginée.
     *
     * Les compteurs (`stats`) portent sur tout le parc filtré, pas sur la seule page. Un véhicule
     * immobilisé après le départ de son agent porte `is_immobilized`, pas `is_on_pause`.
     */
    #[QueryParameter('filter[search]', 'Contenu dans le numéro du véhicule.', type: 'string')]
    #[QueryParameter('filter[is_active]', 'Véhicules actifs (`1`) ou inactifs (`0`).', type: 'string')]
    #[QueryParameter('filter[owner_id]', 'Les véhicules de ce propriétaire.', type: 'string')]
    #[QueryParameter('sort', 'Un de `vehicle_number`, `is_active`, `created_at` ; `-` devant pour l\'ordre décroissant. Par défaut `vehicle_number`.', type: 'string', default: 'vehicle_number')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Véhicules par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListVehicles $list): AdminVehiclePageData
    {
        return $this->guard($request, 'la liste des véhicules',
            'La liste des véhicules n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLES_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * La fiche d'un véhicule : propriétaire, contrats, agent, pauses et préparation.
     */
    public function show(Request $request, string $vehicleId, ShowVehicleDetail $show): AdminVehicleDetailData
    {
        return $this->guard($request, 'la fiche du véhicule',
            'La fiche de ce véhicule n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLE_FAILED',
            fn () => $show($vehicleId));
    }

    /**
     * Crée un véhicule. Renvoie sa fiche.
     *
     * Le statut et les pauses d'un véhicule ne s'écrivent pas à la main : ils suivent les
     * événements de son agent.
     */
    #[Created]
    public function store(Request $request, SaveVehicleData $data, CreateVehicle $create, ShowVehicleDetail $show): AdminVehicleDetailData
    {
        return $this->guard($request, 'la création du véhicule', 'Ce véhicule n\'a pas pu être créé.', 'VEHICLE_CREATE_FAILED',
            function () use ($data, $create, $show) {
                $vehicle = $create($data);
                $this->journal->vehicleCreated($vehicle);

                return $show($vehicle->id)->created();
            });
    }

    /**
     * Modifie un véhicule. Renvoie sa fiche à jour.
     */
    public function update(
        Request $request,
        string $vehicleId,
        SaveVehicleData $data,
        UpdateVehicle $update,
        ShowVehicleDetail $show,
    ): AdminVehicleDetailData {
        return $this->guard($request, 'la modification du véhicule', 'Ce véhicule n\'a pas pu être modifié.', 'VEHICLE_UPDATE_FAILED',
            function () use ($vehicleId, $data, $update, $show) {
                $vehicle = Vehicle::findOrFail($vehicleId);
                $update($vehicle, $data);
                $this->journal->vehicleUpdated($vehicle->refresh());

                return $show($vehicleId);
            });
    }

    /**
     * Supprime un véhicule.
     *
     * Refus : `409 VEHICLE_NOT_DELETABLE` quand il a un contrat, propriétaire ou agent, même
     * terminé.
     */
    #[NoContent]
    public function destroy(Request $request, string $vehicleId, DeleteVehicle $delete): Response
    {
        return $this->guard($request, 'la suppression du véhicule', 'Ce véhicule n\'a pas pu être supprimé.', 'VEHICLE_DELETE_FAILED',
            function () use ($vehicleId, $delete) {
                $vehicle = Vehicle::findOrFail($vehicleId);
                $delete($vehicle);
                $this->journal->vehicleDeleted($vehicle->id, $vehicle->vehicle_number);

                return response()->noContent();
            });
    }
}
