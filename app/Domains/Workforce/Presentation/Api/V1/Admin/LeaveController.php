<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Workforce\Application\Actions\AddHistoricalLeave;
use App\Domains\Workforce\Application\Actions\AddOngoingLeave;
use App\Domains\Workforce\Application\Actions\ApproveLeaveRequest;
use App\Domains\Workforce\Application\Actions\DeleteLeave;
use App\Domains\Workforce\Application\Actions\EndLeave;
use App\Domains\Workforce\Application\Actions\ListDriverLeaveSummaries;
use App\Domains\Workforce\Application\Actions\ListPendingLeaveRequests;
use App\Domains\Workforce\Application\Actions\RejectLeaveRequest;
use App\Domains\Workforce\Application\Actions\ShowDriverLeaveDetail;
use App\Domains\Workforce\Application\Actions\UpdateHistoricalLeave;
use App\Domains\Workforce\Application\Actions\UpdateOngoingLeave;
use App\Domains\Workforce\Application\Data\AdminDriverLeaveDetailData;
use App\Domains\Workforce\Application\Data\AdminDriverLeavePageData;
use App\Domains\Workforce\Application\Data\AdminLeaveRequestData;
use App\Domains\Workforce\Application\Data\EndLeaveData;
use App\Domains\Workforce\Application\Data\LeavePeriodData;
use App\Domains\Workforce\Application\Data\LeaveRequestData;
use App\Domains\Workforce\Application\Data\RejectLeaveData;
use App\Domains\Workforce\Application\Journal\WorkforceJournal;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les pauses, vues de l'administration : la liste des agents, le dossier de l'un d'eux,
 * et la file des demandes à traiter.
 */
#[Group('Workforce — Admin')]
final class LeaveController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `WorkforceJournal`. */
    public function __construct(private readonly WorkforceJournal $journal) {}

    /**
     * La liste des soldes de pauses, un agent par ligne, paginée.
     *
     * Elle montre aussi les anciens agents, au solde de leur dernier contrat, dont l'acquisition
     * s'arrête à la date de fin. Un solde disponible négatif est permis : l'agent a pris d'avance
     * sur son acquisition. Les compteurs portent sur tous les agents, pas la seule page.
     *
     * Refus : `400 INVALID_LIST_QUERY` pour un tri ou un filtre hors liste.
     */
    #[QueryParameter('filter[search]', 'Contenu dans le nom de l\'agent.', type: 'string')]
    #[QueryParameter('filter[status]', 'Agents sous contrat (`active`) ou anciens agents (toute autre valeur).', type: 'string')]
    #[QueryParameter('filter[contract]', 'La durée en mois du contrat de référence.', type: 'int')]
    #[QueryParameter('filter[available]', 'Solde disponible positif (`yes`) ou nul et négatif (`no`).', type: 'string')]
    #[QueryParameter('filter[pending]', 'Avec (`yes`) ou sans (`no`) demande en attente.', type: 'string')]
    #[QueryParameter('sort', 'Un de `name`, `contract_months`, `total_leave_days`, `leave_days_used`, `available_leave_days`, `remaining_leave_days`, `pending_requests` ; `-` devant pour l\'ordre décroissant. Par défaut `-available_leave_days`.', type: 'string', default: '-available_leave_days')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Agents par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListDriverLeaveSummaries $list): AdminDriverLeavePageData
    {
        return $this->guard($request, 'la liste des pauses',
            'La liste des pauses n\'a pas pu être chargée. Réessayez.', 'ADMIN_LEAVES_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Le dossier de pauses d'un agent : son solde et ses pauses.
     *
     * `{driverId}` est l'identifiant de l'agent, pas celui de son compte. Les dates seules sont des
     * jours du Bénin.
     */
    public function show(Request $request, string $driverId, ShowDriverLeaveDetail $show): AdminDriverLeaveDetailData
    {
        return $this->guard($request, 'le dossier de pauses d\'un agent',
            'Ce dossier n\'a pas pu être chargé. Réessayez.', 'ADMIN_LEAVE_DETAIL_FAILED',
            fn () => $show($driverId));
    }

    /**
     * La file des demandes de pause en attente, la plus récente en tête.
     *
     * @return list<AdminLeaveRequestData>
     */
    public function requests(Request $request, ListPendingLeaveRequests $list): array
    {
        return $this->guard($request, 'la file des demandes de pause',
            'Les demandes n\'ont pas pu être chargées. Réessayez.', 'ADMIN_LEAVE_REQUESTS_FAILED',
            fn () => $list());
    }

    // ----- Les écritures -----------------------------------------------------

    /**
     * Approuve une demande : elle devient une pause en cours.
     *
     * Si la pause commence aujourd'hui ou avant, le véhicule est mis en pause et l'agent n'est plus
     * disponible. L'agent et le propriétaire sont prévenus.
     *
     * Refus : `409 LEAVE_NO_ACTIVE_CONTRACT`, `409 LEAVE_ALREADY_ONGOING`.
     */
    public function approve(Request $request, string $id, ApproveLeaveRequest $approve): LeaveRequestData
    {
        return $this->guard($request, "l'approbation d'une pause",
            "Cette demande n'a pas pu être approuvée.", 'LEAVE_APPROVE_FAILED',
            function () use ($id, $approve) {
                $leave = $approve(LeaveRequest::findOrFail($id));
                $this->journal->leaveApproved($leave->load('driver.user'));

                return LeaveRequestData::fromModel($leave);
            });
    }

    /**
     * Refuse une demande, avec un motif ; l'agent est prévenu.
     *
     * Refus : `409 LEAVE_NOT_PENDING` pour une demande qui n'est plus en attente.
     */
    public function reject(Request $request, string $id, RejectLeaveData $data, RejectLeaveRequest $reject): LeaveRequestData
    {
        return $this->guard($request, "le refus d'une pause",
            "Cette demande n'a pas pu être refusée.", 'LEAVE_REJECT_FAILED',
            function () use ($id, $data, $reject) {
                $leave = $reject(LeaveRequest::findOrFail($id), $data->rejectionReason);
                $this->journal->leaveRejected($leave->load('driver.user'), $data->rejectionReason);

                return LeaveRequestData::fromModel($leave);
            });
    }

    /**
     * Clôture une pause en cours à sa date de fin réelle, un jour du Bénin.
     *
     * Les jours ouvrés réellement pris sont recomptés, la pause du véhicule se clôt, et l'agent
     * redevient disponible si aucune autre pause commencée ne le retient.
     *
     * Refus : `409 LEAVE_NOT_ONGOING` ; `422 LEAVE_END_IN_FUTURE`, `422 LEAVE_END_BEFORE_START` sur la date.
     */
    public function end(Request $request, string $id, EndLeaveData $data, EndLeave $end): LeaveRequestData
    {
        return $this->guard($request, "la clôture d'une pause",
            "Cette pause n'a pas pu être clôturée.", 'LEAVE_END_FAILED',
            function () use ($id, $data, $end) {
                $leave = $end(LeaveRequest::findOrFail($id), $data->endDate);
                $this->journal->leaveEnded($leave->load('driver.user'));

                return LeaveRequestData::fromModel($leave);
            });
    }

    /**
     * Pose une pause en cours pour un agent, sans demande de sa part.
     *
     * Si elle commence aujourd'hui ou avant, le véhicule est mis en pause et l'agent n'est plus
     * disponible. `start_date` est un jour du Bénin.
     *
     * Refus : `409 LEAVE_NO_ACTIVE_CONTRACT`, `409 LEAVE_CONTRACT_NOT_STARTED` (contrat provisoire),
     * `409 LEAVE_ALREADY_ONGOING`.
     */
    #[Created]
    public function storeOngoing(Request $request, string $driverId, LeavePeriodData $data, AddOngoingLeave $add): LeaveRequestData
    {
        return $this->guard($request, "l'ajout d'une pause en cours",
            "Cette pause n'a pas pu être ajoutée.", 'LEAVE_ADD_ONGOING_FAILED',
            function () use ($request, $driverId, $data, $add) {
                $driver = Driver::findOrFail($driverId);
                $leave = $add($driver, $data->startDate, $data->requestedDays, (string) $request->user()->id);
                $this->journal->leaveAdded($leave->load('driver.user'), historical: false);

                return LeaveRequestData::fromModel($leave)->created();
            });
    }

    /**
     * Saisit une pause passée, entièrement terminée avant aujourd'hui.
     *
     * Refus : `409 LEAVE_NO_ACTIVE_CONTRACT`, `409 LEAVE_CONTRACT_NOT_STARTED` (contrat provisoire) ;
     * `422 LEAVE_BEFORE_CONTRACT_START`, `422 LEAVE_NOT_ENTIRELY_PAST` sur les dates.
     */
    #[Created]
    public function storeHistorical(Request $request, string $driverId, LeavePeriodData $data, AddHistoricalLeave $add): LeaveRequestData
    {
        return $this->guard($request, "la saisie d'une pause historique",
            "Cette pause n'a pas pu être saisie.", 'LEAVE_ADD_HISTORICAL_FAILED',
            function () use ($request, $driverId, $data, $add) {
                $driver = Driver::findOrFail($driverId);
                $leave = $add($driver, $data->startDate, $data->requestedDays, (string) $request->user()->id);
                $this->journal->leaveAdded($leave->load('driver.user'), historical: true);

                return LeaveRequestData::fromModel($leave)->created();
            });
    }

    /**
     * Corrige une pause terminée.
     *
     * Seule une pause terminée d'origine administrative se corrige : une pause issue d'une demande
     * d'agent a été vécue.
     *
     * Refus : `409 LEAVE_NOT_HISTORICAL` ; `422 LEAVE_NOT_ENTIRELY_PAST` sur les dates.
     */
    public function updateHistorical(Request $request, string $id, LeavePeriodData $data, UpdateHistoricalLeave $correct): LeaveRequestData
    {
        return $this->guard($request, "la correction d'une pause historique",
            "Cette pause n'a pas pu être corrigée.", 'LEAVE_UPDATE_HISTORICAL_FAILED',
            function () use ($id, $data, $correct) {
                $leave = $correct(LeaveRequest::findOrFail($id), $data->startDate, $data->requestedDays);
                $this->journal->leaveCorrected($leave->load('driver.user'));

                return LeaveRequestData::fromModel($leave);
            });
    }

    /**
     * Corrige le début ou la durée d'une pause en cours ; la pause du véhicule suit.
     *
     * Refus : `409 LEAVE_NOT_ONGOING`.
     */
    public function updateOngoing(Request $request, string $id, LeavePeriodData $data, UpdateOngoingLeave $correct): LeaveRequestData
    {
        return $this->guard($request, "la correction d'une pause en cours",
            "Cette pause n'a pas pu être corrigée.", 'LEAVE_UPDATE_ONGOING_FAILED',
            function () use ($id, $data, $correct) {
                $leave = $correct(LeaveRequest::findOrFail($id), $data->startDate, $data->requestedDays);
                $this->journal->leaveCorrected($leave->load('driver.user'));

                return LeaveRequestData::fromModel($leave);
            });
    }

    /**
     * Supprime une pause.
     *
     * Une pause en cours se supprime toujours : la pause du véhicule est annulée, l'agent redevient
     * disponible, et une demande d'agent disparaît avec elle. Une pause terminée ne se supprime que
     * si elle est d'origine administrative.
     *
     * Refus : `409 LEAVE_NOT_DELETABLE`.
     */
    #[NoContent]
    public function destroy(Request $request, string $id, DeleteLeave $delete): Response
    {
        return $this->guard($request, "la suppression d'une pause historique",
            "Cette pause n'a pas pu être supprimée.", 'LEAVE_DELETE_FAILED',
            function () use ($id, $delete) {
                $leave = LeaveRequest::with('driver.user')->findOrFail($id);
                $label = $this->journal->leaveLabel($leave);
                $delete($leave);
                $this->journal->leaveDeleted($leave->id, $label);

                return response()->noContent();
            });
    }
}
