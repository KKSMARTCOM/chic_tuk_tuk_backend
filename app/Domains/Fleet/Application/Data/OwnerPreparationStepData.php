<?php

namespace App\Domains\Fleet\Application\Data;

use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Shared\Data\BaseData;

/** Une étape de préparation vue par le propriétaire : ni auteur, ni montant (2026-10-20). */
final class OwnerPreparationStepData extends BaseData
{
    public function __construct(
        public string $id,
        public string $label,
        public ?string $doneOn,
        public bool $hasProof,
        public bool $isAgentArrival,
        /** L'arrivée de l'agent prévue à cette date (début provisoire), jamais son nom. */
        public ?string $plannedOn = null,
    ) {}

    public static function fromModel(VehicleContractPreparationStep $step, ?string $plannedArrival = null): self
    {
        return new self(
            id: $step->id,
            label: $step->label,
            doneOn: $step->done_on?->toDateString(),
            hasProof: $step->proof_path !== null,
            isAgentArrival: $step->is_agent_arrival,
            plannedOn: $step->is_agent_arrival && $step->done_on === null ? $plannedArrival : null,
        );
    }
}
