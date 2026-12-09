<?php

namespace App\Domains\Fleet\Application\Data;

use App\Domains\Fleet\Domain\VehicleOwnerState;
use App\Models\Vehicle;
use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

final class OwnerVehicleSummaryData extends BaseData
{
    public function __construct(
        public string $id,
        public string $vehicleNumber,
        public ?string $vehicleType,
        /** Actif, En pause, Immobilisé — en attente d'un nouvel agent (spec §6.1) —, En attente de mise en service (2026-10-09), ou Soldé (2026-10-12). */
        #[LiteralTypeScriptType('"active" | "paused" | "immobilized" | "pending" | "completed"')]
        public string $state,
        /** Le motif de la pause en cours, affiché à côté de l'état. */
        public ?string $pauseReasonLabel,
        public ?OwnerContractSummaryData $contract,
        /** L'avancement de la préparation, tant que le véhicule est en attente (spec 2026-10-20, §6.1). */
        public ?int $preparationDone = null,
        public ?int $preparationTotal = null,
    ) {}

    /**
     * L'état du véhicule pour son propriétaire, lu aussi par le dossier admin (2026-11-04).
     * Attend les mêmes relations que `fromModel`.
     */
    public static function ownerState(Vehicle $vehicle): string
    {
        if ($vehicle->liveVehicleContract === null && $vehicle->settledVehicleContract !== null) {
            return 'completed';
        }
        if ($vehicle->liveVehicleContract?->status === 'pending') {
            return 'pending';
        }

        return VehicleOwnerState::of($vehicle->activePause);
    }

    /** Attend un véhicule ayant chargé `activeVehicleContract`, `liveVehicleContract`, `settledVehicleContract` et `activePause`. */
    public static function fromModel(Vehicle $vehicle): self
    {
        $settled = $vehicle->liveVehicleContract === null ? $vehicle->settledVehicleContract : null;
        $contract = $vehicle->activeVehicleContract ?? $settled;
        // Soldé : l'agent qui continue roule pour l'agence, ses pauses ne sont pas celles du
        // propriétaire (spec 2026-10-12, §7.2).
        $pause = $settled ? null : $vehicle->activePause;
        $pending = $vehicle->liveVehicleContract?->status === 'pending' ? $vehicle->liveVehicleContract : null;

        return new self(
            id: $vehicle->id,
            vehicleNumber: $vehicle->vehicle_number,
            vehicleType: $vehicle->vehicle_type,
            // En attente de son premier agent : ni chiffres ni pause à montrer (2026-10-09).
            state: self::ownerState($vehicle),
            pauseReasonLabel: $pause?->reason_label,
            // Le véhicule peut n'avoir aucun contrat actif : c'est un cas réel, que le
            // Blade traite déjà par « Aucun contrat actif pour ce véhicule ».
            contract: $contract ? OwnerContractSummaryData::fromModel($contract) : null,
            // L'arrivée prévue d'un agent (début provisoire) compte comme faite pour le propriétaire.
            preparationDone: $pending ? $pending->preparationSteps->whereNotNull('done_on')->count()
                + ($pending->provisionalDriverContract !== null && $pending->preparationSteps->where('is_agent_arrival', true)->whereNull('done_on')->isNotEmpty() ? 1 : 0) : null,
            preparationTotal: $pending?->preparationSteps->count(),
        );
    }
}
