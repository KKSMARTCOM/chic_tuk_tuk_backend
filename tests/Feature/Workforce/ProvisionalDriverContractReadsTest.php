<?php

namespace Tests\Feature\Workforce;

use App\Domains\Fleet\Application\Data\AdminPreparationData;
use App\Domains\Fleet\Application\Data\OwnerVehicleDetailData;
use App\Domains\Fleet\Application\Data\OwnerVehicleSummaryData;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Actions\ListDriverLeaves;
use App\Domains\Workforce\Application\Actions\ShowDriverContractDetail;
use App\Domains\Workforce\Application\Data\AdminDriverActiveContractData;
use App\Domains\Workforce\Application\Data\DriverLeavesData;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ce qu'on lit d'un contrat agent provisoire : l'étape « prévue », la fiche, l'espace agent. */
class ProvisionalDriverContractReadsTest extends TestCase
{
    use RefreshDatabase;

    private Vehicle $vehicle;

    private VehicleContract $vehicleContract;

    private DriverContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::factory()->profil(Profil::Owner)->create();
        $this->vehicle = Vehicle::factory()->create(['owner_id' => $owner->id]);
        $this->vehicleContract = VehicleContract::factory()->forVehicle($this->vehicle)->create(['owner_id' => $owner->id, 'status' => 'pending', 'start_date' => null]);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $this->vehicleContract->id, 'label' => 'Assurance', 'position' => 1, 'done_on' => '2026-11-01']);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $this->vehicleContract->id, 'label' => PreparationSteps::AGENT_ARRIVAL_LABEL, 'position' => 2, 'is_agent_arrival' => true]);
        $driverUser = User::factory()->profil(Profil::Driver)->create(['name' => 'TOGBE Mesmin']);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        $this->contract = DriverContract::factory()->forVehicleContract($this->vehicleContract)->provisional()
            ->create(['driver_id' => $driver->id, 'start_date' => '2026-12-10']);
    }

    public function test_owner_sees_the_planned_arrival_date_without_the_agent_name(): void
    {
        $detail = OwnerVehicleDetailData::fromModel($this->vehicle->fresh());
        $steps = collect($detail->preparationSteps);

        $this->assertSame('2026-12-10', $steps->firstWhere('isAgentArrival', true)->plannedOn);
        $this->assertNull($steps->firstWhere('isAgentArrival', false)->plannedOn);
        $this->assertStringNotContainsString('TOGBE', json_encode($detail->toArray()));

        $vehicle = Vehicle::with(['activeVehicleContract', 'liveVehicleContract.preparationSteps', 'settledVehicleContract', 'activePause'])->find($this->vehicle->id);
        $this->assertSame(2, OwnerVehicleSummaryData::fromModel($vehicle)->preparationDone);
    }

    public function test_admin_steps_show_the_planned_date(): void
    {
        $steps = collect(AdminPreparationData::forContract($this->vehicleContract)->preparationSteps);

        $this->assertSame('2026-12-10', $steps->firstWhere('isAgentArrival', true)->plannedOn);
    }

    public function test_driver_contract_data_exposes_is_provisional_and_is_deletable(): void
    {
        $detail = app(ShowDriverContractDetail::class)($this->contract->id);

        $this->assertTrue($detail->contract->isProvisional);
        $this->assertTrue($detail->contract->isDeletable);
    }

    public function test_driver_leaves_say_the_contract_has_not_started(): void
    {
        $data = DriverLeavesData::fromArray(app(ListDriverLeaves::class)($this->contract->driver));

        $this->assertFalse($data->contractStarted);
        $this->assertSame('2026-12-10', $data->contractStartDate);
        $this->assertFalse($data->canRequest);
    }

    public function test_driver_file_active_contract_exposes_is_provisional(): void
    {
        $this->assertTrue(AdminDriverActiveContractData::fromModel($this->contract, $this->vehicle)->isProvisional);

        $this->contract->update(['start_confirmed_at' => now()]);
        $this->assertFalse(AdminDriverActiveContractData::fromModel($this->contract->fresh(), $this->vehicle)->isProvisional);
    }
}
