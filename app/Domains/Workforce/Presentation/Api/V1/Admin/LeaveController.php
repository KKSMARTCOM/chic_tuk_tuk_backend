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

    public function index(Request $request, ListDriverLeaveSummaries $list): AdminDriverLeavePageData
    {
        return $this->guard($request, 'la liste des pauses',
            'La liste des pauses n\'a pas pu être chargée. Réessayez.', 'ADMIN_LEAVES_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $driverId, ShowDriverLeaveDetail $show): AdminDriverLeaveDetailData
    {
        return $this->guard($request, 'le dossier de pauses d\'un agent',
            'Ce dossier n\'a pas pu être chargé. Réessayez.', 'ADMIN_LEAVE_DETAIL_FAILED',
            fn () => $show($driverId));
    }

    /** @return list<AdminLeaveRequestData> */
    public function requests(Request $request, ListPendingLeaveRequests $list): array
    {
        return $this->guard($request, 'la file des demandes de pause',
            'Les demandes n\'ont pas pu être chargées. Réessayez.', 'ADMIN_LEAVE_REQUESTS_FAILED',
            fn () => $list());
    }

    // ----- Les écritures -----------------------------------------------------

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
