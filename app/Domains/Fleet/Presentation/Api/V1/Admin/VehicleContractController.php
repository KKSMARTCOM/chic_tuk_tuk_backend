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
use Dedoc\Scramble\Attributes\QueryParameter;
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

    /**
     * La liste des contrats propriétaires, paginée.
     *
     * Chaque ligne annonce si le contrat se modifie (`is_editable`) et se supprime
     * (`is_deletable`).
     */
    #[QueryParameter('sort', 'Un de `created_at`, `start_date`, `total_amount` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Contrats par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListVehicleContracts $list): AdminVehicleContractPageData
    {
        return $this->guard($request, 'la liste des contrats propriétaires',
            'La liste des contrats n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLE_CONTRACTS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * La fiche d'un contrat propriétaire : montants, cumuls, paiements par mois, agents et, tant
     * qu'il est en attente, ses étapes de préparation.
     */
    public function show(Request $request, string $contractId, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, 'la fiche du contrat propriétaire',
            'La fiche de ce contrat n\'a pas pu être chargée. Réessayez.', 'ADMIN_VEHICLE_CONTRACT_FAILED',
            fn () => $show($contractId));
    }

    /**
     * Crée le contrat d'un véhicule, au nom de son propriétaire.
     *
     * Avec `pending`, le contrat naît en attente (`pending`), sans date de début : le véhicule se
     * prépare, ses étapes sont copiées de la liste par défaut, et il commencera avec son premier
     * agent. Sinon il naît actif à `start_date` (un jour du Bénin). Le versement et la taxe
     * journaliers de la durée choisie sont figés à la création ; les charges laissées vides
     * prennent les valeurs par défaut.
     *
     * Refus :
     * - `409 VEHICLE_HAS_ACTIVE_CONTRACT` : un véhicule n'a jamais deux contrats actifs (un contrat
     *   en attente compte comme actif) ;
     * - `409 VEHICLE_HAS_NO_OWNER` : pas de contrat sur un véhicule sans propriétaire ;
     * - `403 CONTRACT_AMOUNT_LOCKED` : le montant total ne suit pas la durée choisie, et seul un
     *   administrateur peut le changer ;
     * - `422` sur `contract_months` : la durée n'existe pas dans les réglages.
     */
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

    /**
     * Modifie un contrat propriétaire.
     *
     * Un contrat ne passe pas à « Soldé » par ici (`422` sur `status`) : il se solde par la route
     * dédiée, et un contrat soldé ne change plus de statut. Un changement de durée reprend les
     * montants journaliers des réglages ; sinon le contrat garde les siens.
     *
     * Refus :
     * - `409 VEHICLE_CONTRACT_HAS_ACTIVE_DRIVER` : le véhicule, ou celui vers lequel on déplace le
     *   contrat, a un agent actif ;
     * - `409 VEHICLE_CONTRACT_ALREADY_STARTED` : un contrat qui a eu un agent, un paiement ou une
     *   fiche ne repasse pas en attente ;
     * - `409 VEHICLE_HAS_ACTIVE_CONTRACT`, `409 VEHICLE_HAS_NO_OWNER` : sur le véhicule visé ;
     * - `403 CONTRACT_AMOUNT_LOCKED` : le montant total ne suit pas la durée.
     */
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

    /**
     * Corrige le montant investi d'un contrat.
     *
     * Refus : `409 VEHICLE_CONTRACT_CANCELLED` sur un contrat annulé.
     */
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

    /**
     * Solde un contrat dont les deux cumuls sont atteints.
     *
     * On ne solde qu'un contrat prêt : sa date de fin devient le dernier jour du mois où le
     * dernier cumul a été atteint, et les fiches en brouillon d'après ce mois sont retirées. Le
     * propriétaire est prévenu.
     *
     * Refus :
     * - `409 VEHICLE_CONTRACT_NOT_READY` : les deux cumuls ne sont pas atteints ;
     * - `409 VEHICLE_CONTRACT_LATER_STATEMENT` : une fiche validée est postérieure au mois de fin,
     *   à annuler d'abord.
     */
    public function settle(Request $request, string $contractId, SettleVehicleContract $settle, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, 'le solde du contrat propriétaire', 'Ce contrat n\'a pas pu être soldé.', 'VEHICLE_CONTRACT_SETTLE_FAILED',
            function () use ($contractId, $settle, $show) {
                $settle(VehicleContract::findOrFail($contractId));

                return $show($contractId);
            });
    }

    /**
     * Supprime un contrat propriétaire. Le véhicule n'est pas touché.
     *
     * Refus :
     * - `409 VEHICLE_CONTRACT_ACTIVE` : un contrat actif ne se supprime pas ;
     * - `409 VEHICLE_CONTRACT_NOT_DELETABLE` : il a eu des agents, internes ou sous contrat, des
     *   paiements, des versements ou des pauses véhicule.
     */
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

    /**
     * Les valeurs proposées d'un nouveau contrat.
     *
     * Les durées et leur montant total, puis les trois charges par défaut, tirés des réglages.
     */
    public function defaults(Request $request, ShowVehicleContractDefaults $show): VehicleContractDefaultsData
    {
        return $this->guard($request, 'les valeurs par défaut des contrats propriétaires',
            'Les valeurs par défaut du contrat n\'ont pas pu être chargées. Réessayez.', 'VEHICLE_CONTRACT_DEFAULTS_FAILED',
            fn () => $show());
    }
}
