<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un agent sous contrat prend le véhicule (2026-10-09) : l'affectation interne en
 * cours se termine la VEILLE, et un contrat propriétaire en attente commence ce jour-là.
 *
 * ⚠️ À appeler dans la transaction qui crée le contrat agent, avant sa création : un refus
 * ici annule tout.
 */
final class TakeOverVehicle
{
    public function __construct(
        private readonly EndInternalAssignment $endAssignment,
        private readonly FleetJournal $journal,
        private readonly FleetNotifications $notifier,
    ) {}

    public function __invoke(VehicleContract $contract, string $driverStartDate, Driver $driver): TakeOverResult
    {
        $contract = VehicleContract::query()->lockForUpdate()->findOrFail($contract->id);
        $start = Carbon::parse($driverStartDate)->startOfDay();

        $ended = null;
        $assignment = $contract->activeInternalAssignment;
        if ($assignment) {
            if ($start->lte($assignment->start_date->copy()->startOfDay())) {
                throw ValidationException::withMessages(['start_date' => 'Le contrat doit commencer après le début de l\'affectation interne en cours ('.$assignment->start_date->format('d/m/Y').').']);
            }
            $ended = ($this->endAssignment)($assignment, $start->copy()->subDay()->toDateString(), 'driver_contract', null);
        }

        $activated = false;
        if ($contract->status === 'pending') {
            $contract->update(['status' => 'active', 'start_date' => $start->toDateString()]);
            // Mise en service : l'arrivée du premier agent se coche à sa date (2026-10-20).
            PreparationSteps::markAgentArrival($contract, $start->toDateString());
            $activated = true;
        }

        if ($ended) {
            $this->journal->internalAssignmentEnded($ended, $driver);
        }
        if ($activated) {
            $activatedContract = $contract->fresh('vehicle.owner');
            $this->journal->vehicleContractActivated($activatedContract, $driver);
            // Après la transaction : une notification ne fait jamais échouer l'arrivée d'un agent.
            DB::afterCommit(fn () => $this->notifier->vehicleInService($activatedContract));
        }

        return new TakeOverResult($ended, $activated);
    }
}
