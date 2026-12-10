<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Data\AdminAvailableVehicleData;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Application\Actions\ConfirmDriverContractStart;
use App\Domains\Workforce\Application\Actions\DeleteDriverContract;
use App\Domains\Workforce\Application\Actions\EndDriverContract;
use App\Domains\Workforce\Application\Actions\ListAssignableVehicles;
use App\Domains\Workforce\Application\Actions\ListDriverContracts;
use App\Domains\Workforce\Application\Actions\PostponeDriverContractStart;
use App\Domains\Workforce\Application\Actions\ReopenDriverContract;
use App\Domains\Workforce\Application\Actions\ShowDriverContractDetail;
use App\Domains\Workforce\Application\Actions\UpdateDriverContract;
use App\Domains\Workforce\Application\Data\AdminDriverContractDetailData;
use App\Domains\Workforce\Application\Data\AdminDriverContractPageData;
use App\Domains\Workforce\Application\Data\DriverContractStartDateData;
use App\Domains\Workforce\Application\Data\EndDriverContractData;
use App\Domains\Workforce\Application\Data\UpdateDriverContractData;
use App\Domains\Workforce\Application\Journal\WorkforceJournal;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les contrats agents, vus de l'administration — ex-Admin\DriverContractController (F4).
 *
 * Pas de création ici : un contrat agent naît avec l'agent, depuis sa création ou son
 * édition. Les écritures renvoient la fiche du contrat à jour.
 */
#[Group('Workforce — Admin')]
final class DriverContractController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `WorkforceJournal`. */
    public function __construct(private readonly WorkforceJournal $journal) {}

    /**
     * La liste des contrats agents, paginée.
     *
     * Refus : `400 INVALID_LIST_QUERY` pour un tri hors liste.
     */
    #[QueryParameter('sort', 'Un de `created_at`, `start_date` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Contrats par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListDriverContracts $list): AdminDriverContractPageData
    {
        return $this->guard($request, 'la liste des contrats agents',
            'La liste des contrats n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVER_CONTRACTS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Les véhicules vers lesquels déplacer un contrat agent.
     *
     * @return list<AdminAvailableVehicleData>
     */
    public function assignableVehicles(Request $request, ListAssignableVehicles $list): array
    {
        return $this->guard($request, 'la liste des véhicules assignables',
            'Les véhicules n\'ont pas pu être chargés. Réessayez.', 'ASSIGNABLE_VEHICLES_FAILED',
            fn () => $list());
    }

    /**
     * La fiche d'un contrat agent.
     *
     * Pour un contrat provisoire, `contract.is_provisional` est vrai et `contract.start_date` est la
     * date prévue. Les jours de pause viennent du même calcul que l'écran des pauses. Les dates
     * seules sont des jours du Bénin.
     */
    public function show(Request $request, string $contractId, ShowDriverContractDetail $show): AdminDriverContractDetailData
    {
        return $this->guard($request, 'la fiche du contrat agent',
            'La fiche de ce contrat n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVER_CONTRACT_FAILED',
            fn () => $show($contractId));
    }

    /**
     * Modifie la date de début, la durée et, au besoin, le véhicule d'un contrat agent.
     *
     * Changer de véhicule fait suivre le contrat propriétaire. Un contrat provisoire garde une date
     * prévue jamais passée (`422` sur `start_date`), et son propriétaire est prévenu du report ou
     * du changement de véhicule.
     *
     * Refus : `409 DRIVER_CONTRACT_LOCKED` pour un contrat qui a des pauses ou des paiements ;
     * `409 VEHICLE_WITHOUT_CONTRACT`, `409 VEHICLE_ALREADY_ASSIGNED`, `409 OWNER_HAS_NO_FREE_VEHICLE`,
     * `409 VEHICLE_AWAITS_RENEWAL` pour le nouveau véhicule ; `409 DRIVER_CONTRACT_ALREADY_STARTED`
     * quand le début vient d'être confirmé.
     */
    public function update(
        Request $request,
        string $contractId,
        UpdateDriverContractData $data,
        UpdateDriverContract $update,
        ShowDriverContractDetail $show,
    ): AdminDriverContractDetailData {
        return $this->guard($request, 'la modification du contrat agent',
            'Ce contrat n\'a pas pu être modifié.', 'DRIVER_CONTRACT_UPDATE_FAILED',
            function () use ($contractId, $data, $update, $show) {
                $contract = DriverContract::findOrFail($contractId);
                $update($contract, $data);
                $this->journal->driverContractUpdated($contract->refresh()->load('driver.user'));

                return $show($contractId);
            });
    }

    /**
     * Termine un contrat agent : la date de fin, la raison, une note.
     *
     * Le véhicule est immobilisé en attendant un nouvel agent. `end_date` est un jour du Bénin.
     *
     * Refus : `409 DRIVER_CONTRACT_NOT_ACTIVE` pour un contrat déjà terminé ;
     * `409 DRIVER_CONTRACT_NOT_STARTED` pour un contrat provisoire ;
     * `422 DRIVER_CONTRACT_END_IN_FUTURE` et `422 DRIVER_CONTRACT_END_BEFORE_START` sur la date.
     */
    public function end(
        Request $request,
        string $contractId,
        EndDriverContractData $data,
        EndDriverContract $end,
        ShowDriverContractDetail $show,
    ): AdminDriverContractDetailData {
        return $this->guard($request, 'la clôture du contrat agent',
            'Ce contrat n\'a pas pu être terminé.', 'DRIVER_CONTRACT_END_FAILED',
            function () use ($contractId, $data, $end, $show) {
                $contract = DriverContract::findOrFail($contractId);
                $end($contract, $data);
                $this->journal->driverContractEnded($contract->refresh()->load('driver.user'), $data->endReason);

                return $show($contractId);
            });
    }

    /**
     * Confirme le début effectif d'un contrat provisoire : la date réelle, aujourd'hui ou avant.
     *
     * Les paiements des jours passés depuis cette date sont générés. La date n'est jamais future,
     * jamais antérieure à l'ajout de l'agent, jamais dans un mois couvert par une fiche validée
     * (`422` sur `start_date`). Un jour du Bénin.
     *
     * Refus : `409 DRIVER_CONTRACT_ALREADY_STARTED` quand le début est déjà confirmé.
     */
    public function confirmStart(
        Request $request,
        string $contractId,
        DriverContractStartDateData $data,
        ConfirmDriverContractStart $confirm,
        ShowDriverContractDetail $show,
    ): AdminDriverContractDetailData {
        return $this->guard($request, 'la confirmation du début du contrat agent',
            'Le début de ce contrat n\'a pas pu être confirmé.', 'DRIVER_CONTRACT_CONFIRM_START_FAILED',
            function () use ($contractId, $data, $confirm, $show) {
                $result = $confirm(DriverContract::findOrFail($contractId), $data->startDate);
                $this->journal->driverContractStartConfirmed($result->contract->load('driver.user'), $result->generatedPayments);

                return $show($contractId);
            });
    }

    /**
     * Reporte le début prévu d'un contrat provisoire, et prévient le propriétaire.
     *
     * La nouvelle date n'est jamais passée et diffère de l'actuelle (`422` sur `start_date`).
     *
     * Refus : `409 DRIVER_CONTRACT_ALREADY_STARTED` quand le début est déjà confirmé.
     */
    public function postponeStart(
        Request $request,
        string $contractId,
        DriverContractStartDateData $data,
        PostponeDriverContractStart $postpone,
        ShowDriverContractDetail $show,
    ): AdminDriverContractDetailData {
        return $this->guard($request, 'le report du début du contrat agent',
            'Le début prévu de ce contrat n\'a pas pu être reporté.', 'DRIVER_CONTRACT_POSTPONE_START_FAILED',
            function () use ($contractId, $data, $postpone, $show) {
                $contract = DriverContract::findOrFail($contractId);
                $previous = $contract->start_date->toDateString();
                $contract = $postpone($contract, $data->startDate);
                $this->journal->driverContractStartPostponed($contract->load('driver.user'), $previous);

                return $show($contractId);
            });
    }

    /**
     * Annule la fin d'un contrat agent saisie par erreur.
     *
     * Le contrat redevient actif, le véhicule reprend et le propriétaire est prévenu. Aucun
     * paiement n'est généré : `days_to_generate` annonce les jours à générer par période. Les
     * pauses clôturées ou supprimées par la fin ne reviennent pas.
     *
     * Refus : `409 DRIVER_CONTRACT_NOT_ENDED`, `409 DRIVER_HAS_ACTIVE_CONTRACT`,
     * `409 DRIVER_CONTRACT_VEHICLE_TAKEN`, `409 DRIVER_CONTRACT_VEHICLE_CONTRACT_CLOSED`,
     * `409 DRIVER_CONTRACT_STATEMENT_VALIDATED`.
     */
    public function reopen(
        Request $request,
        string $contractId,
        ReopenDriverContract $reopen,
        ShowDriverContractDetail $show,
        FleetNotifications $notifier,
    ): AdminDriverContractDetailData {
        return $this->guard($request, 'la réouverture du contrat agent',
            'La fin de ce contrat n\'a pas pu être annulée.', 'DRIVER_CONTRACT_REOPEN_FAILED',
            function () use ($contractId, $reopen, $show, $notifier) {
                $contract = $reopen(DriverContract::findOrFail($contractId));
                $this->journal->driverContractReopened($contract->load('driver.user'));
                // Après la transaction : le propriétaire voyait son véhicule immobilisé.
                if ($contract->vehicle) {
                    $notifier->vehicleBackAfterReopen($contract->vehicle);
                }

                return $show($contractId);
            });
    }

    /**
     * Supprime un contrat agent terminé ou provisoire qui n'a pas servi.
     *
     * Supprimer un contrat provisoire annonce au propriétaire que l'arrivée est annulée.
     *
     * Refus : `409 DRIVER_CONTRACT_ACTIVE` pour un contrat en cours ;
     * `409 DRIVER_CONTRACT_NOT_DELETABLE` pour un contrat qui a des pauses ou des paiements.
     */
    #[NoContent]
    public function destroy(Request $request, string $contractId, DeleteDriverContract $delete): Response
    {
        return $this->guard($request, 'la suppression du contrat agent',
            'Ce contrat n\'a pas pu être supprimé.', 'DRIVER_CONTRACT_DELETE_FAILED',
            function () use ($contractId, $delete) {
                $contract = DriverContract::with('driver.user')->findOrFail($contractId);
                $delete($contract);
                $this->journal->driverContractDeleted($contract->id, $contract->driver);

                return response()->noContent();
            });
    }
}
