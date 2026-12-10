<?php

namespace Tests\Feature\Workforce;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Application\Actions\UpdateDriverContract;
use App\Domains\Workforce\Application\Data\UpdateDriverContractData;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Un contrat agent naît avec une date de début provisoire, à l'ajout, à l'édition et en reconduction. */
class ProvisionalDriverContractCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        Role::firstOrCreate(['name' => 'driver', 'guard_name' => 'web']);
        Carbon::setTestNow('2026-12-09 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(array $permissions): self
    {
        Auth::forgetGuards();
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    private function owner(): User
    {
        $owner = User::factory()->profil(Profil::Owner)->create(['name' => 'KINIGBE']);
        $owner->assignRole(Role::firstOrCreate(['name' => 'proprietaire', 'guard_name' => 'web']));

        return $owner;
    }

    /** @return array{0: User, 1: Vehicle, 2: VehicleContract} */
    private function pendingVehicle(bool $stepsDone = true): array
    {
        $owner = $this->owner();
        $vehicle = Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => 'P-'.random_int(100, 999)]);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['owner_id' => $owner->id, 'status' => 'pending', 'start_date' => null]);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => 'Formalités administratives', 'position' => 1, 'done_on' => $stepsDone ? '2026-12-01' : null]);
        VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => PreparationSteps::AGENT_ARRIVAL_LABEL, 'position' => 2, 'is_agent_arrival' => true]);

        return [$owner, $vehicle, $contract];
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'TOGBE Mesmin', 'email' => null, 'phone' => '90'.random_int(100000, 999999), 'password' => 'MotDePasse2026!',
            'adresse' => null, 'license_number' => 'B', 'agent_code' => null, 'agent_id' => null, 'contract_mode' => 'new',
            'owner_id' => null, 'vehicle_id' => null, 'contract_months' => null, 'start_date' => null,
            'renewal_agent_code' => null, 'renewal_agent_id' => null, 'renewal_owner_id' => null, 'renewal_vehicle_id' => null,
            'renewal_contract_months' => null, 'renewal_start_date' => null,
        ], $overrides);
    }

    private function ownerTitles(User $owner): array
    {
        return Notification::where('user_id', $owner->id)->pluck('title')->all();
    }

    public function test_creating_a_driver_with_a_vehicle_creates_a_provisional_contract(): void
    {
        [$owner, $vehicle, $vehicleContract] = $this->pendingVehicle();

        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'contract_months' => 30, 'start_date' => '2026-12-10',
        ]))->assertCreated();

        $contract = DriverContract::sole();
        $this->assertTrue($contract->isProvisional());
        $this->assertSame('2026-12-10', $contract->start_date->toDateString());
        $vehicleContract->refresh();
        $this->assertSame('pending', $vehicleContract->status);
        $this->assertNull($vehicleContract->start_date);
        $this->assertNull($vehicleContract->preparationSteps()->where('is_agent_arrival', true)->value('done_on'));
        $this->assertSame(['Arrivée de votre agent'], $this->ownerTitles($owner));
        $this->assertSame(0, Payment::count());
    }

    public function test_same_rule_on_edit_and_on_renewal(): void
    {
        // Édition : un agent sans contrat rattaché à un véhicule en attente.
        [$owner, $vehicle] = $this->pendingVehicle();
        $driver = Driver::factory()->create();
        $this->as(['edit-drivers'])->putJson("/api/v1/admin/drivers/{$driver->id}", [
            'name' => 'Agent Édité', 'email' => null, 'phone' => '97000001', 'adresse' => null, 'license_number' => 'B',
            'agent_code' => null, 'agent_id' => null, 'owner_mode' => 'existing', 'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id,
            'existing_contract_months' => 30, 'existing_start_date' => '2026-12-11',
        ])->assertOk();
        $this->assertTrue(DriverContract::where('driver_id', $driver->id)->sole()->isProvisional());

        // Reconduction : un véhicule en service dont l'agent est parti.
        [$renewalOwner, $renewalVehicle, $pause] = $this->vehicleLeftByAnAgent();
        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'contract_mode' => 'renewal', 'renewal_owner_id' => $renewalOwner->id, 'renewal_vehicle_id' => $renewalVehicle->id,
            'renewal_contract_months' => 24, 'renewal_start_date' => '2026-12-10',
        ]))->assertCreated();
        $renewed = DriverContract::where('vehicle_id', $renewalVehicle->id)->where('status', 'active')->sole();
        $this->assertTrue($renewed->isProvisional());
        $this->assertNull($pause->fresh()->end_date);
    }

    /** @return array{0: User, 1: Vehicle, 2: VehiclePause} */
    private function vehicleLeftByAnAgent(): array
    {
        $owner = $this->owner();
        $vehicle = Vehicle::factory()->create(['owner_id' => $owner->id, 'is_active' => false]);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['owner_id' => $owner->id, 'start_date' => '2026-06-01', 'contract_months' => 24]);
        DriverContract::factory()->forVehicleContract($contract)->create(['status' => 'ended', 'start_date' => '2026-06-01', 'end_date' => '2026-11-30']);
        $pause = VehiclePause::factory()->forContract($contract)->create(['start_date' => '2026-12-01', 'end_date' => null, 'reason_type' => 'agent_change']);

        return [$owner, $vehicle, $pause];
    }

    public function test_a_pending_vehicle_with_an_unchecked_step_is_refused_and_not_listed(): void
    {
        [$owner, $vehicle] = $this->pendingVehicle(stepsDone: false);
        [$readyOwner, $readyVehicle] = $this->pendingVehicle();

        $listed = collect($this->as(['create-drivers'])->getJson('/api/v1/admin/drivers/owners-for-new-contract')->assertOk()->json())
            ->flatMap(fn ($o) => collect($o['vehicles'])->pluck('id'))->all();
        $this->assertNotContains($vehicle->id, $listed);
        $this->assertContains($readyVehicle->id, $listed);

        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'contract_months' => 30, 'start_date' => '2026-12-10',
        ]))->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->assertSame(0, DriverContract::count());
    }

    public function test_a_vehicle_between_two_agents_is_still_offered_as_today_and_its_agent_change_pause_stays_open(): void
    {
        [$owner, $vehicle, $pause] = $this->vehicleLeftByAnAgent();

        $renewals = collect($this->as(['create-drivers'])->getJson('/api/v1/admin/drivers/owners-for-renewal')->assertOk()->json())
            ->flatMap(fn ($o) => collect($o['vehicles'])->pluck('id'))->all();
        $this->assertContains($vehicle->id, $renewals);

        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'contract_mode' => 'renewal', 'renewal_owner_id' => $owner->id, 'renewal_vehicle_id' => $vehicle->id,
            'renewal_contract_months' => 24, 'renewal_start_date' => '2026-12-10',
        ]))->assertCreated();

        $this->assertNull($pause->fresh()->end_date);
        $this->assertFalse((bool) $vehicle->fresh()->is_active);
    }

    public function test_the_agent_receives_bookings_while_provisional(): void
    {
        [$owner, $vehicle] = $this->pendingVehicle();
        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'contract_months' => 30, 'start_date' => '2026-12-10',
        ]))->assertCreated();

        $driver = DriverContract::sole()->driver;
        $this->assertSame($vehicle->id, $driver->currentVehicle?->id);
        $this->assertTrue((bool) $driver->is_available);
    }

    public function test_changing_the_date_of_a_provisional_contract_notifies_a_postponement(): void
    {
        [$owner, $vehicle, $vehicleContract] = $this->pendingVehicle();
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => '2026-12-10', 'contract_months' => 30]);

        app(UpdateDriverContract::class)($contract, new UpdateDriverContractData('2026-12-15', 30, $vehicle->id));

        $this->assertSame('2026-12-15', $contract->fresh()->start_date->toDateString());
        $this->assertSame('pending', $vehicleContract->fresh()->status);
        $this->assertSame(['Arrivée de votre agent reportée'], $this->ownerTitles($owner));
    }

    public function test_moving_a_provisional_contract_notifies_both_owners_and_checks_the_new_vehicle_steps(): void
    {
        [$oldOwner, , $oldContract] = $this->pendingVehicle();
        [$newOwner, $newVehicle, $newContract] = $this->pendingVehicle();
        [, $unreadyVehicle] = $this->pendingVehicle(stepsDone: false);
        $contract = DriverContract::factory()->forVehicleContract($oldContract)->provisional()->create(['start_date' => '2026-12-10', 'contract_months' => 30]);

        try {
            app(UpdateDriverContract::class)($contract, new UpdateDriverContractData('2026-12-10', 30, $unreadyVehicle->id));
            $this->fail('Un véhicule aux étapes incomplètes devait être refusé.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('vehicle_id', $e->errors());
        }

        app(UpdateDriverContract::class)($contract->fresh(), new UpdateDriverContractData('2026-12-10', 30, $newVehicle->id));

        $this->assertSame($newContract->id, $contract->fresh()->vehicle_contract_id);
        $this->assertSame('pending', $newContract->fresh()->status);
        $this->assertSame(['Arrivée de votre agent annulée'], $this->ownerTitles($oldOwner));
        $this->assertSame(['Arrivée de votre agent'], $this->ownerTitles($newOwner));
    }

    /** Une date prévue passée n'aurait ni sens pour le propriétaire, ni de confirmation possible. */
    public function test_a_past_planned_date_is_refused_on_create_edit_renewal_and_contract_edit(): void
    {
        [$owner, $vehicle] = $this->pendingVehicle();
        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id, 'contract_months' => 30, 'start_date' => '2026-12-08',
        ]))->assertUnprocessable()->assertJsonValidationErrors('start_date');

        $driver = Driver::factory()->create();
        $this->as(['edit-drivers'])->putJson("/api/v1/admin/drivers/{$driver->id}", [
            'name' => 'Agent Édité', 'email' => null, 'phone' => '97000002', 'adresse' => null, 'license_number' => 'B',
            'agent_code' => null, 'agent_id' => null, 'owner_mode' => 'existing', 'owner_id' => $owner->id, 'vehicle_id' => $vehicle->id,
            'existing_contract_months' => 30, 'existing_start_date' => '2026-12-08',
        ])->assertUnprocessable()->assertJsonValidationErrors('existing_start_date');

        [$renewalOwner, $renewalVehicle] = $this->vehicleLeftByAnAgent();
        $this->as(['create-drivers'])->postJson('/api/v1/admin/drivers', $this->payload([
            'contract_mode' => 'renewal', 'renewal_owner_id' => $renewalOwner->id, 'renewal_vehicle_id' => $renewalVehicle->id,
            'renewal_contract_months' => 24, 'renewal_start_date' => '2026-12-01',
        ]))->assertUnprocessable()->assertJsonValidationErrors('renewal_start_date');
        $this->assertSame(0, DriverContract::where('status', 'active')->count());

        // Aujourd'hui reste permis ; une date déjà passée mais inchangée ne bloque pas une autre modification.
        $contract = DriverContract::factory()->forVehicleContract($vehicle->liveVehicleContract)->provisional()->create(['start_date' => '2026-12-07', 'contract_months' => 30]);
        try {
            app(UpdateDriverContract::class)($contract, new UpdateDriverContractData('2026-12-08', 30, $vehicle->id));
            $this->fail('Une nouvelle date passée devait être refusée.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_date', $e->errors());
        }
        app(UpdateDriverContract::class)($contract->fresh(), new UpdateDriverContractData('2026-12-07', 36, $vehicle->id));
        $this->assertSame(36, (int) $contract->fresh()->contract_months);
        app(UpdateDriverContract::class)($contract->fresh(), new UpdateDriverContractData('2026-12-09', 36, $vehicle->id));
        $this->assertSame('2026-12-09', $contract->fresh()->start_date->toDateString());
    }

    /** Une confirmation passée entre la lecture et le verrou : la modification ne traite plus le contrat en provisoire. */
    public function test_a_contract_confirmed_meanwhile_is_not_edited_as_provisional(): void
    {
        [, $vehicle, $vehicleContract] = $this->pendingVehicle();
        $stale = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => '2026-12-10', 'contract_months' => 30]);
        DriverContract::whereKey($stale->id)->update(['start_confirmed_at' => now()]);

        try {
            app(UpdateDriverContract::class)($stale, new UpdateDriverContractData('2026-12-15', 30, $vehicle->id));
            $this->fail('La modification devait être refusée.');
        } catch (ApiException $e) {
            $this->assertSame('DRIVER_CONTRACT_ALREADY_STARTED', $e->errorCode);
        }
        $this->assertSame('2026-12-10', $stale->fresh()->start_date->toDateString());
    }
}
