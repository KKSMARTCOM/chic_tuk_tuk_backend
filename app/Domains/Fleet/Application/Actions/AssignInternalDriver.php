<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Rules\InternalAssignmentRules;
use App\Domains\Workforce\Application\Actions\SyncDriverAvailability;
use App\Domains\Workforce\Domain\Rules\VehicleAssignmentRules;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Affecter un agent en interne (2026-10-09). Aucun paiement n'en découle. */
final class AssignInternalDriver
{
    public function __construct(private readonly SyncDriverAvailability $syncAvailability) {}

    public function __invoke(VehicleContract $contract, Driver $driver, string $startDate, ?string $notes, ?User $by): InternalAssignment
    {
        return DB::transaction(function () use ($contract, $driver, $startDate, $notes, $by) {
            $contract = VehicleContract::query()->lockForUpdate()->findOrFail($contract->id);

            InternalAssignmentRules::assertContractOpen($contract);
            InternalAssignmentRules::assertVehicleFree($contract);
            InternalAssignmentRules::assertDriverFree($driver);
            VehicleAssignmentRules::assertAccountOpen($driver);

            $start = Carbon::parse($startDate)->startOfDay();
            if ($contract->start_date !== null && $start->lt($contract->start_date->copy()->startOfDay())) {
                throw ValidationException::withMessages(['start_date' => 'L\'affectation ne peut pas commencer avant le contrat propriétaire ('.$contract->start_date->format('d/m/Y').').']);
            }

            $assignment = InternalAssignment::create([
                'vehicle_contract_id' => $contract->id,
                'driver_id' => $driver->id,
                'start_date' => $start->toDateString(),
                'notes' => $notes,
                'created_by' => $by?->id,
            ]);
            ($this->syncAvailability)($driver);

            return $assignment;
        });
    }
}
