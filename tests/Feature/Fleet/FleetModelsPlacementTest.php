<?php

namespace Tests\Feature\Fleet;

use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\PreparationStepTemplate;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractChargeDefaults;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehicleContractTerm;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les modèles de Fleet vivent dans leur domaine, sous les mêmes alias stockés (2026-12). */
class FleetModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    private const MODELS = [
        Vehicle::class, VehicleContract::class, VehicleContractTerm::class, VehicleContractChargeDefaults::class,
        VehiclePause::class, VehicleContractPreparationStep::class, PreparationStepTemplate::class, InternalAssignment::class,
    ];

    public function test_les_modeles_de_fleet_vivent_dans_leur_domaine(): void
    {
        foreach (self::MODELS as $class) {
            $this->assertTrue(class_exists($class), $class);
            $this->assertFileDoesNotExist(app_path('Models/'.class_basename($class).'.php'));
        }
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('vehicle', (new Vehicle)->getMorphClass());
        $this->assertSame('vehicle_contract', (new VehicleContract)->getMorphClass());
        $this->assertSame('vehicle_pause', (new VehiclePause)->getMorphClass());
    }

    public function test_les_fabriques_suivent(): void
    {
        foreach ([Vehicle::class, VehicleContract::class, VehiclePause::class, VehicleContractPreparationStep::class, PreparationStepTemplate::class, InternalAssignment::class] as $class) {
            $this->assertInstanceOf($class, $class::factory()->create());
        }
    }
}
