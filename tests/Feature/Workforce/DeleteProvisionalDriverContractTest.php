<?php

namespace Tests\Feature\Workforce;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Application\Actions\DeleteDriverContract;
use App\Domains\Workforce\Application\Actions\ShowDriverContractDetail;
use App\Domains\Workforce\Application\Actions\UpdateDriverContract;
use App\Domains\Workforce\Application\Data\AdminDriverActiveContractData;
use App\Domains\Workforce\Application\Data\UpdateDriverContractData;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

/** L'agent ne vient pas : son contrat encore provisoire se supprime. */
class DeleteProvisionalDriverContractTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->owner = User::factory()->profil(Profil::Owner)->create();
        $this->vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id, 'vehicle_number' => '014']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_provisional_contract_is_deleted_and_the_owner_is_told(): void
    {
        $vehicleContract = VehicleContract::factory()->forVehicle($this->vehicle)->create(['status' => 'pending', 'start_date' => null]);
        $driver = Driver::factory()->create(['is_available' => true]);
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['driver_id' => $driver->id, 'start_date' => '2026-12-10']);

        app(DeleteDriverContract::class)($contract);

        $this->assertDatabaseMissing('driver_contracts', ['id' => $contract->id]);
        $this->assertSame('pending', $vehicleContract->fresh()->status);
        $notification = Notification::where('user_id', $this->owner->id)->sole();
        $this->assertSame('Arrivée de votre agent annulée', $notification->title);
        $this->assertStringContainsString('10/12/2026', $notification->message);
    }

    public function test_deleting_a_provisional_contract_between_two_agents_leaves_the_agent_change_pause_untouched(): void
    {
        $vehicleContract = VehicleContract::factory()->forVehicle($this->vehicle)->create(['start_date' => '2026-06-01']);
        $this->vehicle->update(['is_active' => false]);
        // La pause du départ précédent, close par erreur la veille de la date prévue : elle ne doit pas être rouverte.
        $closed = VehiclePause::factory()->forContract($vehicleContract)->create(['start_date' => '2026-11-01', 'end_date' => '2026-12-09', 'reason_type' => 'agent_change']);
        $open = VehiclePause::factory()->forContract($vehicleContract)->create(['start_date' => '2026-12-01', 'end_date' => null, 'reason_type' => 'agent_change']);
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => '2026-12-10']);

        app(DeleteDriverContract::class)($contract);

        $this->assertNull($open->fresh()->end_date);
        $this->assertSame('2026-12-09', $closed->fresh()->end_date->toDateString());
        $this->assertFalse((bool) $this->vehicle->fresh()->is_active);
    }

    public function test_a_confirmed_active_contract_is_still_not_deletable(): void
    {
        $contract = DriverContract::factory()->forVehicleContract(VehicleContract::factory()->forVehicle($this->vehicle)->create())->create();

        try {
            app(DeleteDriverContract::class)($contract);
            $this->fail('Un contrat actif confirmé ne se supprime pas.');
        } catch (ApiException $e) {
            $this->assertSame('DRIVER_CONTRACT_ACTIVE', $e->errorCode);
        }
    }

    /** L'agent provisoire prend des courses : ses commissions ne doivent rien verrouiller. */
    public function test_a_commission_does_not_lock_a_provisional_contract(): void
    {
        $vehicleContract = VehicleContract::factory()->forVehicle($this->vehicle)->create(['status' => 'pending', 'start_date' => null]);
        $driver = Driver::factory()->create();
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['driver_id' => $driver->id, 'start_date' => '2026-12-10']);
        $commission = Payment::factory()->create([
            'driver_id' => $driver->id, 'driver_contract_id' => $contract->id, 'vehicle_contract_id' => $vehicleContract->id,
            'payment_type' => 'commission', 'amount' => 500, 'net_amount' => 500,
        ]);

        $detail = app(ShowDriverContractDetail::class)($contract->id);
        $this->assertTrue($detail->contract->isEditable);
        $this->assertTrue($detail->contract->isDeletable);
        $this->assertTrue(AdminDriverActiveContractData::fromModel($contract, $this->vehicle)->editable);

        $moved = app(UpdateDriverContract::class)($contract, new UpdateDriverContractData('2026-12-11', (int) $contract->contract_months, $this->vehicle->id));
        $this->assertSame('2026-12-11', $moved->start_date->toDateString());

        app(DeleteDriverContract::class)($contract->fresh());

        $this->assertDatabaseMissing('driver_contracts', ['id' => $contract->id]);
        $this->assertNull($commission->fresh()->driver_contract_id, 'la commission reste à l’agent, détachée du contrat');
    }
}
