<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Finance\Application\Actions\GenerateDriverContractPayments;
use App\Domains\Fleet\Application\Actions\EndVehiclePauseBeforeAgentStart;
use App\Domains\Fleet\Application\Actions\TakeOverVehicle;
use App\Models\DriverContract;
use App\Models\VehicleContract;
use App\Shared\Http\ApiException;
use App\Shared\Support\BeninDate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Le début effectif d'un contrat agent (2026-12-09) : la date réelle devient le début du contrat
 * agent, celui du contrat propriétaire en attente et le premier jour de paiement.
 *
 * Ce que faisait autrefois la création du contrat se fait ici, à la date réelle : la pause du
 * véhicule se ferme la veille, une affectation interne se termine la veille, un contrat
 * propriétaire en attente passe en service (`TakeOverVehicle`). Les jours ouvrés passés depuis la
 * date réelle sont générés aussitôt ; le jour même reste à la génération du soir, sauf si elle est
 * déjà passée.
 */
final class ConfirmDriverContractStart
{
    /** L'heure de la génération du soir, au Bénin (`app:generate-daily`). */
    private const EVENING_GENERATION = '23:30';

    public function __construct(
        private readonly EndVehiclePauseBeforeAgentStart $endVehiclePause,
        private readonly TakeOverVehicle $takeOver,
        private readonly SyncDriverAvailability $syncAvailability,
        private readonly GenerateDriverContractPayments $generate,
    ) {}

    public function __invoke(DriverContract $contract, string $startDate): ConfirmStartResult
    {
        return DB::transaction(function () use ($contract, $startDate) {
            $contract = DriverContract::query()->lockForUpdate()->with(['driver', 'vehicle'])->findOrFail($contract->id);
            if (! $contract->isProvisional()) {
                throw new ApiException(409, 'DRIVER_CONTRACT_ALREADY_STARTED', 'Le début effectif de ce contrat est déjà confirmé.');
            }

            $start = Carbon::parse($startDate)->startOfDay();
            $today = BeninDate::startOfToday();
            $added = $contract->created_at->copy()->timezone(BeninDate::TIMEZONE)->startOfDay();
            if ($start->gt($today)) {
                throw ValidationException::withMessages(['start_date' => 'La date de début effectif ne peut pas être dans le futur.']);
            }
            if ($start->lt(Carbon::parse($added->toDateString()))) {
                throw ValidationException::withMessages(['start_date' => 'La date de début effectif ne peut pas être antérieure à l\'ajout de l\'agent ('.$added->format('d/m/Y').').']);
            }

            $vehicleContract = VehicleContract::findOrFail($contract->vehicle_contract_id);
            if ($contract->vehicle) {
                // La pause « changement d'agent » se ferme la veille, le véhicule repart.
                ($this->endVehiclePause)($contract->vehicle, $start->toDateString());
                $contract->vehicle->update(['is_active' => true]);
            }
            ($this->takeOver)($vehicleContract, $start->toDateString(), $contract->driver);

            $contract->update(['start_date' => $start->toDateString(), 'start_confirmed_at' => now()]);
            ($this->syncAvailability)($contract->driver->refresh());

            $generated = 0;
            $until = $this->eveningPassed() ? $today : $today->copy()->subDay();
            if ($start->lte($until)) {
                $generated = ($this->generate)($contract->refresh(), $start, $until, [], 'Début effectif confirmé')->created;
            }

            return new ConfirmStartResult($contract->refresh(), $generated);
        });
    }

    private function eveningPassed(): bool
    {
        return now(BeninDate::TIMEZONE)->format('H:i') >= self::EVENING_GENERATION;
    }
}
