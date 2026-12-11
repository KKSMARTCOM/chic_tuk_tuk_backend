<?php

namespace App\Domains\Fleet\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Workforce\Domain\Models\Driver;
use Carbon\Carbon;

/**
 * Les traces de Fleet (2026-12) : véhicules, contrats propriétaires, affectations internes,
 * préparation d'un véhicule et leurs réglages. Sorties mot pour mot de `ActivityJournal`, qui
 * garde la plomberie (`record()`, `changes()`).
 *
 * Le statut et les pauses d'un véhicule ne s'écrivent plus à la main depuis le 2026-10-21 :
 * `vehicle.status_changed` et `vehicle.pause_*` ne nomment plus que des lignes anciennes.
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie ; ce qu'aucune
 * personne ne déclenche (début du contrat à l'arrivée du premier agent, objectif atteint à
 * la validation d'une fiche) se trace depuis l'action.
 */
final class FleetJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    public function vehicleCreated(Vehicle $vehicle): void
    {
        $this->journal->record(ActivityEvent::VehicleCreated, $vehicle, "a ajouté le véhicule {$vehicle->vehicle_number}");
    }

    public function vehicleUpdated(Vehicle $vehicle): void
    {
        $this->journal->record(ActivityEvent::VehicleUpdated, $vehicle, "a modifié le véhicule {$vehicle->vehicle_number}");
    }

    public function vehicleDeleted(string $vehicleId, string $vehicleNumber): void
    {
        $this->journal->record(
            ActivityEvent::VehicleDeleted,
            null,
            "a supprimé le véhicule {$vehicleNumber}",
            ['vehicle_id' => $vehicleId, 'vehicle_number' => $vehicleNumber],
        );
    }

    public function vehicleContractCreated(VehicleContract $contract): void
    {
        $this->journal->record(
            ActivityEvent::VehicleContractCreated,
            $contract->vehicle,
            "a créé le contrat de {$contract->contract_months} mois du véhicule {$contract->vehicle?->vehicle_number}",
            ['contract_id' => $contract->id],
        );
    }

    public function internalAssignmentCreated(InternalAssignment $assignment): void
    {
        $assignment->loadMissing('driver.user', 'vehicleContract.vehicle');
        $this->journal->record(
            ActivityEvent::InternalAssignmentCreated,
            $assignment->vehicleContract,
            "a affecté {$this->driverName($assignment->driver)} en interne sur {$assignment->vehicleContract?->vehicle?->vehicle_number}",
            ['internal_assignment_id' => $assignment->id, 'start_date' => $assignment->start_date->toDateString()],
        );
    }

    /** `$successor` : l'agent dont le contrat a terminé l'affectation, s'il y en a un. */
    public function internalAssignmentEnded(InternalAssignment $assignment, ?Driver $successor = null): void
    {
        $assignment->loadMissing('driver.user', 'vehicleContract.vehicle');
        $vehicle = $assignment->vehicleContract?->vehicle?->vehicle_number;
        $description = $successor
            ? "l'affectation interne de {$this->driverName($assignment->driver)} sur {$vehicle} a été terminée par le contrat de {$this->driverName($successor)}"
            : "a terminé l'affectation interne de {$this->driverName($assignment->driver)} sur {$vehicle}";

        $this->journal->record(
            ActivityEvent::InternalAssignmentEnded,
            $assignment->vehicleContract,
            $description,
            ['internal_assignment_id' => $assignment->id, 'end_date' => $assignment->end_date?->toDateString()],
        );
    }

    // ----- Préparation du véhicule (2026-10-20) — objet : le contrat ------------------------

    public function preparationStepDone(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepDone, $step, "a coché « {$step->label} » (faite le {$step->done_on?->format('d/m/Y')})");
    }

    public function preparationStepRedated(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepRedated, $step, "a daté « {$step->label} » du {$step->done_on?->format('d/m/Y')}");
    }

    public function preparationStepUndone(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepUndone, $step, "a décoché « {$step->label} »");
    }

    public function preparationStepAdded(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepAdded, $step, "a ajouté l'étape « {$step->label} »");
    }

    public function preparationStepRenamed(VehicleContractPreparationStep $step, string $previous): void
    {
        $this->preparation(ActivityEvent::PreparationStepRenamed, $step, "a renommé l'étape « {$previous} » en « {$step->label} »");
    }

    public function preparationStepRemoved(VehicleContract $contract, string $label): void
    {
        $contract->loadMissing('vehicle');
        $this->journal->record(ActivityEvent::PreparationStepRemoved, $contract, "a retiré l'étape « {$label} » de la préparation de {$contract->vehicle?->vehicle_number}", ['label' => $label]);
    }

    public function preparationProofAttached(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationProofAttached, $step, "a joint une preuve à « {$step->label} »");
    }

    public function preparationProofRemoved(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationProofRemoved, $step, "a retiré la preuve de « {$step->label} »");
    }

    private function preparation(ActivityEvent $event, VehicleContractPreparationStep $step, string $what): void
    {
        $contract = $step->vehicleContract()->with('vehicle')->first();
        $this->journal->record($event, $contract, "{$what} sur la préparation de {$contract?->vehicle?->vehicle_number}", [
            'step_id' => $step->id, 'label' => $step->label, 'done_on' => $step->done_on?->toDateString(),
        ]);
    }

    public function vehicleContractActivated(VehicleContract $contract, Driver $driver): void
    {
        $contract->loadMissing('vehicle');
        $driver->loadMissing('user');
        $this->journal->record(
            ActivityEvent::VehicleContractActivated,
            $contract,
            "le contrat de {$contract->vehicle?->vehicle_number} a commencé le {$contract->start_date->format('d/m/Y')} avec {$this->driverName($driver)}",
            ['start_date' => $contract->start_date->toDateString()],
        );
    }

    /** @param  'revenue'|'charges'  $target */
    public function vehicleContractTargetReached(VehicleContract $contract, string $target, string $monthKey): void
    {
        $contract->loadMissing('vehicle');
        $what = $target === 'revenue' ? 'le revenu total' : 'le total des charges';
        $this->journal->record(
            ActivityEvent::VehicleContractTargetReached,
            $contract,
            "{$what} de {$contract->vehicle?->vehicle_number} est atteint (fiche de ".Carbon::parse($monthKey.'-01')->translatedFormat('F Y').')',
            ['target' => $target, 'month' => $monthKey],
        );
    }

    public function vehicleContractCompleted(VehicleContract $contract): void
    {
        $contract->loadMissing('vehicle');
        $this->journal->record(
            ActivityEvent::VehicleContractCompleted,
            $contract,
            "a soldé le contrat de {$contract->vehicle?->vehicle_number} au {$contract->end_date->format('d/m/Y')}",
            ['end_date' => $contract->end_date->toDateString()],
        );
    }

    public function vehicleContractUpdated(VehicleContract $contract): void
    {
        $this->journal->record(
            ActivityEvent::VehicleContractUpdated,
            $contract->vehicle,
            "a modifié le contrat du véhicule {$contract->vehicle?->vehicle_number}",
            ['contract_id' => $contract->id],
        );
    }

    public function vehicleContractInvestedAmountUpdated(VehicleContract $contract, ?float $previous, float $amount): void
    {
        $contract->loadMissing('vehicle');
        $from = $previous !== null ? number_format($previous, 0, ',', ' ').' F' : 'aucun';
        $this->journal->record(
            ActivityEvent::VehicleContractInvestedAmountUpdated,
            $contract,
            "a corrigé le montant investi du contrat de {$contract->vehicle?->vehicle_number} : {$from} → ".number_format($amount, 0, ',', ' ').' F',
            ['previous' => $previous, 'invested_amount' => $amount],
        );
    }

    public function vehicleContractDeleted(string $contractId, ?Vehicle $vehicle): void
    {
        $this->journal->record(
            ActivityEvent::VehicleContractDeleted,
            $vehicle,
            "a supprimé un contrat du véhicule {$vehicle?->vehicle_number}",
            ['contract_id' => $contractId],
        );
    }

    // ----- Réglages ----------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function contractTermsUpdated(array $before, array $after): void
    {
        $this->journal->record(ActivityEvent::ContractTermsUpdated, null, 'a modifié les réglages des contrats propriétaires', $this->journal->changes($before, $after));
    }

    /**
     * Les seules étapes changées (2026-10-20) : une ligne `step:{id}` par
     * étape ajoutée (de null), retirée (vers null) ou renommée, et `order` quand les étapes gardées
     * ont changé de place.
     *
     * @param  list<array{id: string, label: string}>  $before
     * @param  list<array{id: string, label: string}>  $after
     */
    public function preparationStepsUpdated(array $before, array $after): void
    {
        $old = collect($before)->pluck('label', 'id');
        $new = collect($after)->pluck('label', 'id');
        $changes = [];
        foreach ($new as $id => $label) {
            if (($old[$id] ?? null) !== $label) {
                $changes["step:{$id}"] = ['from' => $old[$id] ?? null, 'to' => $label];
            }
        }
        foreach ($old as $id => $label) {
            if (! $new->has($id)) {
                $changes["step:{$id}"] = ['from' => $label, 'to' => null];
            }
        }
        $kept = fn ($steps, $other) => $steps->keys()->filter(fn ($id) => $other->has($id))->values()->all();
        if ($kept($old, $new) !== $kept($new, $old)) {
            $changes['order'] = ['from' => $old->values()->all(), 'to' => $new->values()->all()];
        }

        $this->journal->record(ActivityEvent::PreparationStepsUpdated, null, 'a modifié les étapes de préparation par défaut', $changes ? ['changes' => $changes] : []);
    }

    private function driverName(?Driver $driver): string
    {
        return $driver?->user?->name ?? 'un agent';
    }
}
