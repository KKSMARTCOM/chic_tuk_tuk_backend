<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Rattacher un agent à un véhicule avec une date de début PROVISOIRE (2026-12-09).
 *
 * Seul chemin de création d'un contrat agent : ajout et édition d'un agent, reconduction. Le
 * contrat roule (le véhicule est occupé, l'agent reçoit des courses) mais ne produit rien avant
 * son début effectif (`ConfirmDriverContractStart`) : ni la pause du véhicule ni le contrat
 * propriétaire ne bougent ici. Le propriétaire apprend la date prévue, jamais le nom de l'agent.
 *
 * À appeler dans la transaction de l'appelant, après ses propres vérifications.
 */
final class CreateProvisionalDriverContract
{
    public function __construct(private readonly FleetNotifications $notifier) {}

    public function __invoke(Driver $driver, Vehicle $vehicle, VehicleContract $vehicleContract, string $startDate, int $contractMonths): DriverContract
    {
        PreparationSteps::assertReadyForAgent($vehicleContract);

        $elsewhere = $driver->activeInternalAssignment;
        if ($elsewhere && $elsewhere->vehicle_contract_id !== $vehicleContract->id) {
            throw new ApiException(409, 'DRIVER_INTERNALLY_ASSIGNED_ELSEWHERE', 'Cet agent est affecté en interne à un autre véhicule : terminez d\'abord cette affectation.');
        }

        $contract = DriverContract::create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'vehicle_contract_id' => $vehicleContract->id,
            'start_date' => $startDate,
            'start_confirmed_at' => null,
            'contract_months' => $contractMonths,
            'status' => 'active',
        ]);

        // Après la transaction : une notification ne fait jamais échouer l'ajout d'un agent.
        DB::afterCommit(fn () => $this->notifier->agentArrivalPlanned($contract->fresh('vehicle.owner')));

        return $contract;
    }
}
