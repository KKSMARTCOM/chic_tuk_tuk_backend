<?php

namespace Tests\Feature\Workforce;

use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** La date de début provisoire d'un contrat agent : la colonne, le modèle et les règles. */
class ProvisionalDriverContractRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_contracts_are_confirmed_by_the_migration(): void
    {
        $migration = require database_path('migrations/2026_12_09_100000_add_start_confirmed_at_to_driver_contracts.php');
        $contract = DriverContract::factory()->create();
        $migration->down();
        DB::table('driver_contracts')->where('id', $contract->id)->update(['created_at' => '2026-11-23 14:21:58']);

        $migration->up();

        $this->assertSame('2026-11-23 14:21:58', (string) DB::table('driver_contracts')->where('id', $contract->id)->value('start_confirmed_at'));
    }

    /** L'image précédente tourne encore après la migration : ses contrats doivent naître effectifs. */
    public function test_a_contract_inserted_without_the_column_is_effective(): void
    {
        $row = DriverContract::factory()->make()->getAttributes();
        unset($row['start_confirmed_at']);
        $row['id'] = (string) Str::uuid();
        $row['created_at'] = $row['updated_at'] = now();

        DB::table('driver_contracts')->insert($row);

        $this->assertNotNull(DB::table('driver_contracts')->where('id', $row['id'])->value('start_confirmed_at'));
    }

    public function test_is_provisional_follows_the_column(): void
    {
        $this->assertFalse(DriverContract::factory()->create()->isProvisional());
        $this->assertTrue(DriverContract::factory()->provisional()->create()->isProvisional());
    }

    public function test_effective_scope_leaves_out_provisional_contracts(): void
    {
        $confirmed = DriverContract::factory()->create();
        DriverContract::factory()->provisional()->create();

        $this->assertSame([$confirmed->id], DriverContract::query()->effective()->pluck('id')->all());
    }

    public function test_assert_started_refuses_a_provisional_contract(): void
    {
        DriverContractRules::assertStarted(DriverContract::factory()->create());

        try {
            DriverContractRules::assertStarted(DriverContract::factory()->provisional()->create());
            $this->fail('Un contrat provisoire devait être refusé.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('DRIVER_CONTRACT_NOT_STARTED', $e->errorCode);
        }
    }

    private function pendingWithSteps(?string $firstDoneOn): VehicleContract
    {
        $contract = VehicleContract::factory()->create(['status' => 'pending', 'start_date' => null]);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => 'Assurance', 'position' => 1, 'done_on' => $firstDoneOn]);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => PreparationSteps::AGENT_ARRIVAL_LABEL, 'position' => 2, 'is_agent_arrival' => true]);

        return $contract;
    }

    public function test_assert_ready_for_agent_refuses_a_pending_contract_with_an_unchecked_step(): void
    {
        $this->expectException(ValidationException::class);

        PreparationSteps::assertReadyForAgent($this->pendingWithSteps(null));
    }

    public function test_assert_ready_for_agent_ignores_the_arrival_step_and_active_contracts(): void
    {
        PreparationSteps::assertReadyForAgent($this->pendingWithSteps('2026-11-01'));
        PreparationSteps::assertReadyForAgent(VehicleContract::factory()->create(['status' => 'active']));

        $this->assertTrue(true);
    }

    public function test_provisional_driver_contract_relation(): void
    {
        $vehicleContract = VehicleContract::factory()->create(['status' => 'pending', 'start_date' => null]);
        DriverContract::factory()->forVehicleContract($vehicleContract)->create(['status' => 'ended', 'end_date' => now()]);
        $provisional = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create();

        $this->assertSame($provisional->id, $vehicleContract->provisionalDriverContract()->first()?->id);
    }
}
