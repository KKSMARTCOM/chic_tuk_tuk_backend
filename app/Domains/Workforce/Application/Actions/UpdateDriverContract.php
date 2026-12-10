<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Fleet\Application\Actions\EndVehiclePauseBeforeAgentStart;
use App\Domains\Fleet\Application\Actions\TakeOverVehicle;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Application\Data\UpdateDriverContractData;
use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Domains\Workforce\Domain\Rules\VehicleAssignmentRules;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Shared\Http\ApiException;
use App\Shared\Support\BeninDate;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

/** Modifier un contrat agent — ex-Admin\DriverContractController::update(). */
final class UpdateDriverContract
{
    public function __construct(
        private readonly EndVehiclePauseBeforeAgentStart $endVehiclePause,
        private readonly TakeOverVehicle $takeOver,
        private readonly FleetNotifications $notifier,
    ) {}

    public function __invoke(DriverContract $contract, UpdateDriverContractData $data): DriverContract
    {
        $vehicle = $data->vehicleId ? Vehicle::findOrFail($data->vehicleId) : $contract->vehicle;

        if ($contract->isProvisional()) {
            return $this->updateProvisional($contract, $data, $vehicle);
        }

        return $this->updateContract($contract, [
            'start_date' => $data->startDate,
            'contract_months' => $data->contractMonths,
        ], $vehicle);
    }

    /**
     * Un contrat au début provisoire (2026-12-09) se modifie sans fermer de pause ni mettre de
     * contrat propriétaire en service : rien n'a commencé. Une nouvelle date est un report ; un
     * autre véhicule doit être prêt, et chacun des deux propriétaires est prévenu.
     */
    private function updateProvisional(DriverContract $contract, UpdateDriverContractData $data, Vehicle $vehicle): DriverContract
    {
        $before = ['vehicle' => $contract->vehicle, 'date' => $contract->start_date->copy()];

        $contract = DB::transaction(function () use ($contract, $data, $vehicle) {
            $contract = DriverContract::query()->lockForUpdate()->findOrFail($contract->id);
            // Confirmé entre la lecture et le verrou : ce n'est plus une modification sans effet.
            if (! $contract->isProvisional()) {
                throw new ApiException(409, 'DRIVER_CONTRACT_ALREADY_STARTED', 'Le début effectif de ce contrat vient d\'être confirmé : rechargez la fiche.');
            }
            $newDate = Carbon::parse($data->startDate)->startOfDay();
            if (! $newDate->isSameDay($contract->start_date) && $newDate->lt(BeninDate::startOfToday())) {
                throw ValidationException::withMessages(['start_date' => 'La date de début prévue ne peut pas être passée.']);
            }
            $update = ['start_date' => $data->startDate, 'contract_months' => $data->contractMonths];

            if ($vehicle->id !== $contract->vehicle_id) {
                VehicleAssignmentRules::assertAssignable($vehicle, $contract->driver_id, $contract->id);
                VehicleAssignmentRules::assertNotAwaitingRenewal($vehicle);
                $vehicleContract = $vehicle->liveVehicleContract;
                if (! $vehicleContract) {
                    throw new ApiException(409, 'VEHICLE_WITHOUT_CONTRACT', "Le véhicule {$vehicle->vehicle_number} n'a pas de contrat propriétaire actif ou en attente.");
                }
                PreparationSteps::assertReadyForAgent($vehicleContract);
                $update['vehicle_id'] = $vehicle->id;
                $update['vehicle_contract_id'] = $vehicleContract->id;
            }

            $contract->update($update);

            return $contract->refresh()->load('vehicle.owner');
        });

        if ($before['vehicle'] && $before['vehicle']->id !== $contract->vehicle_id) {
            $this->notifier->agentArrivalCancelled($before['vehicle'], $before['date']);
            $this->notifier->agentArrivalPlanned($contract);
        } elseif (! $before['date']->isSameDay($contract->start_date)) {
            $this->notifier->agentArrivalPostponed($contract);
        }

        return $contract;
    }

    /**
     * Modifie la date de début, la durée et, au besoin, le véhicule d'un contrat agent.
     *
     * Corrigé le 2026-09-26 :
     *  - la règle « modifiable seulement sans pause agent ni paiement » n'était portée que
     *    par la vue Blade du dossier ; le service l'impose ;
     *  - changer de véhicule gardait le `vehicle_contract_id` de l'ancien, et les
     *    paiements suivants partaient sur le mauvais contrat véhicule. Le contrat suit
     *    désormais le contrat véhicule actif du nouveau véhicule, qui doit en avoir un.
     */
    private function updateContract(DriverContract $contract, array $data, Vehicle $vehicle): DriverContract
    {
        return DB::transaction(function () use ($contract, $data, $vehicle) {
            if (DriverContractRules::hasHistory($contract)) {
                throw new ApiException(
                    409,
                    'DRIVER_CONTRACT_LOCKED',
                    'Ce contrat ne peut plus être modifié directement car il a des pauses ou paiements liés. '
                        .'Pour changer de véhicule, terminez ce contrat et créez-en un nouveau.'
                );
            }

            $updateData = [
                'start_date' => $data['start_date'],
                'contract_months' => $data['contract_months'],
            ];

            if ($vehicle->id !== $contract->vehicle_id) {
                VehicleAssignmentRules::assertAssignable($vehicle, $contract->driver_id, $contract->id);
                VehicleAssignmentRules::assertNotAwaitingRenewal($vehicle);

                $vehicleContract = $vehicle->liveVehicleContract;
                if (! $vehicleContract) {
                    throw new ApiException(
                        409,
                        'VEHICLE_WITHOUT_CONTRACT',
                        "Le véhicule {$vehicle->vehicle_number} n'a pas de contrat propriétaire actif ou en attente."
                    );
                }

                // La pause du véhicule d'arrivée se ferme la veille du début (2026-10-06).
                ($this->endVehiclePause)($vehicle, $data['start_date']);

                // Son affectation interne se termine la veille, un contrat en attente commence (2026-10-09).
                ($this->takeOver)($vehicleContract, $data['start_date'], $contract->driver);

                $updateData['vehicle_id'] = $vehicle->id;
                $updateData['vehicle_contract_id'] = $vehicleContract->id;
            }

            $contract->update($updateData);

            return $contract->refresh();
        });
    }
}
