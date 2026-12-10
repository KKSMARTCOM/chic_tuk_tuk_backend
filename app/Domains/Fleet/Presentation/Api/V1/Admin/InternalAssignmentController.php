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
use App\Domains\Workforce\Domain\Models\Driver;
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

    /**
     * Affecte un agent de l'agence au véhicule d'un contrat, sans contrat agent. Renvoie la fiche
     * du contrat.
     *
     * L'agent conduit le tricycle sans payer de versement journalier. L'affectation ne coche
     * aucune étape de préparation : pour le propriétaire, rien ne se passe avant le premier agent
     * sous contrat. `start_date` est un jour du Bénin, jamais avant le début du contrat (`422`).
     *
     * Refus :
     * - `409 VEHICLE_CONTRACT_CLOSED` : le contrat est soldé ou annulé ;
     * - `409 VEHICLE_ALREADY_DRIVEN` : le véhicule a déjà un agent, sous contrat ou interne ;
     * - `409 DRIVER_ALREADY_ASSIGNED` : l'agent conduit déjà un tricycle ;
     * - `409 DRIVER_ACCOUNT_DISABLED` : le compte de l'agent est fermé.
     */
    #[Created]
    public function store(Request $request, string $contractId, AssignInternalDriverData $data, AssignInternalDriver $assign, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $contractId, $data, $assign, $show) {
            $assignment = $assign(VehicleContract::findOrFail($contractId), Driver::findOrFail($data->driverId), $data->startDate, $data->notes, $request->user());
            $this->journal->internalAssignmentCreated($assignment);

            return $show($contractId)->created();
        });
    }

    /**
     * Termine une affectation interne. Renvoie la fiche du contrat.
     *
     * `end_date` est un jour du Bénin, jamais avant le début de l'affectation (`422`).
     *
     * Refus : `409 INTERNAL_ASSIGNMENT_ENDED` quand elle est déjà terminée.
     */
    public function end(Request $request, string $assignmentId, EndInternalAssignmentData $data, EndInternalAssignment $end, ShowVehicleContractDetail $show): AdminVehicleContractDetailData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $assignmentId, $data, $end, $show) {
            $assignment = InternalAssignment::findOrFail($assignmentId);
            $this->journal->internalAssignmentEnded($end($assignment, $data->endDate, 'manual', $request->user()));

            return $show($assignment->vehicle_contract_id);
        });
    }

    /**
     * Les agents qu'on peut affecter en interne.
     *
     * Compte actif, sans contrat agent actif ni affectation interne en cours, triés par nom.
     *
     * @return list<InternalAssignmentCandidateData>
     */
    public function availableDrivers(Request $request, ListInternalAssignmentCandidates $list): array
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list());
    }
}
