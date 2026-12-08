<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Application\Actions\AssignInternalDriver;
use App\Domains\Fleet\Application\Actions\EndInternalAssignment;
use App\Domains\Fleet\Application\Actions\ShowVehicleContractDetail;
use App\Domains\Fleet\Application\Data\InternalAssignmentCandidateData;
use App\Domains\Fleet\Application\Data\AssignInternalDriverData;
use App\Domains\Fleet\Application\Data\EndInternalAssignmentData;
use App\Models\Driver;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Les affectations internes (2026-10-09). */
final class InternalAssignmentController
{
    use GuardsInternalFailures;

    public function __construct(private readonly FleetJournal $journal) {}

    public function store(Request $request, string $contractId, AssignInternalDriverData $data, AssignInternalDriver $assign, ShowVehicleContractDetail $show): JsonResponse
    {
        return $this->respond($request, function () use ($request, $contractId, $data, $assign, $show) {
            $assignment = $assign(VehicleContract::findOrFail($contractId), Driver::findOrFail($data->driverId), $data->startDate, $data->notes, $request->user());
            $this->journal->internalAssignmentCreated($assignment);

            return response()->json($show($contractId), 201);
        });
    }

    public function end(Request $request, string $assignmentId, EndInternalAssignmentData $data, EndInternalAssignment $end, ShowVehicleContractDetail $show): JsonResponse
    {
        return $this->respond($request, function () use ($request, $assignmentId, $data, $end, $show) {
            $assignment = InternalAssignment::findOrFail($assignmentId);
            $this->journal->internalAssignmentEnded($end($assignment, $data->endDate, 'manual', $request->user()));

            return response()->json($show($assignment->vehicle_contract_id));
        });
    }

    /** Les agents libres : actifs, sans contrat agent ni affectation interne en cours. */
    public function availableDrivers(Request $request): JsonResponse
    {
        return $this->respond($request, fn () => response()->json(
            Driver::query()
                ->with('user')
                ->whereHas('user', fn ($q) => $q->where('is_active', true))
                ->whereDoesntHave('driverContracts', fn ($q) => $q->where('status', 'active'))
                ->whereDoesntHave('internalAssignments', fn ($q) => $q->whereNull('end_date'))
                ->get()
                ->sortBy(fn (Driver $driver) => mb_strtolower((string) $driver->user?->name))
                ->map(fn (Driver $driver) => new InternalAssignmentCandidateData($driver->id, $driver->user?->name, $driver->user?->phone))
                ->values()
        ));
    }

    private function respond(Request $request, \Closure $action): JsonResponse
    {
        return $this->guard($request, 'l\'enregistrement d\'une affectation interne', 'L\'affectation n\'a pas pu être enregistrée. Réessayez.', 'INTERNAL_ASSIGNMENT_FAILED', $action);
    }
}
