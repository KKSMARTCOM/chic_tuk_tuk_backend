<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\AssignInternalDriver;
use App\Domains\Fleet\Application\Actions\EndInternalAssignment;
use App\Domains\Fleet\Application\Actions\ListInternalAssignmentCandidates;
use App\Domains\Fleet\Application\Actions\ShowVehicleContractDetail;
use App\Domains\Fleet\Application\Data\AdminVehicleContractDetailData;
use App\Domains\Fleet\Application\Data\AssignInternalDriverData;
use App\Domains\Fleet\Application\Data\EndInternalAssignmentData;
use App\Domains\Fleet\Application\Data\InternalAssignmentCandidateData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Models\Driver;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Les affectations internes (2026-10-09). */
#[Group('Fleet — Admin')]
final class InternalAssignmentController
{
    use GuardsInternalFailures;

    private const WHAT = 'l\'enregistrement d\'une affectation interne';

    private const MESSAGE = 'L\'affectation n\'a pas pu être enregistrée. Réessayez.';

    private const CODE = 'INTERNAL_ASSIGNMENT_FAILED';

    public function __construct(private readonly FleetJournal $journal) {}

    #[Created]
    public function store(Request $request, string $contractId, AssignInternalDriverData $data, AssignInternalDriver $assign, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $contractId, $data, $assign, $show) {
            $assignment = $assign(VehicleContract::findOrFail($contractId), Driver::findOrFail($data->driverId), $data->startDate, $data->notes, $request->user());
            $this->journal->internalAssignmentCreated($assignment);

            return $show($contractId)->created();
        });
    }

    public function end(Request $request, string $assignmentId, EndInternalAssignmentData $data, EndInternalAssignment $end, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $assignmentId, $data, $end, $show) {
            $assignment = InternalAssignment::findOrFail($assignmentId);
            $this->journal->internalAssignmentEnded($end($assignment, $data->endDate, 'manual', $request->user()));

            return $show($assignment->vehicle_contract_id);
        });
    }

    /** @return list<InternalAssignmentCandidateData> */
    public function availableDrivers(Request $request, ListInternalAssignmentCandidates $list): array
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list());
    }
}
