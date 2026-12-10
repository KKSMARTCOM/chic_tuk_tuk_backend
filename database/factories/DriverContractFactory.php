<?php

namespace Database\Factories;

use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DriverContract>
 */
class DriverContractFactory extends Factory
{
    protected $model = DriverContract::class;

    public function definition(): array
    {
        return [
            'driver_id' => Driver::factory(),
            'vehicle_id' => Vehicle::factory(),
            'vehicle_contract_id' => VehicleContract::factory(),
            'start_date' => now()->subMonths(6)->startOfMonth(),
            'start_confirmed_at' => now(),
            'end_date' => null,
            'contract_months' => 24,
            'status' => 'active',
        ];
    }

    /** Début pas encore confirmé : la date de début est prévue. */
    public function provisional(): static
    {
        return $this->state(fn () => ['start_confirmed_at' => null]);
    }

    /** Cohérence : le contrat agent porte sur le véhicule du contrat véhicule. */
    public function forVehicleContract(VehicleContract $contract): static
    {
        return $this->state(fn () => [
            'vehicle_contract_id' => $contract->id,
            'vehicle_id' => $contract->vehicle_id,
        ]);
    }
}
