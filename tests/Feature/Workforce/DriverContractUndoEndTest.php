<?php

namespace Tests\Feature\Workforce;

use App\Domains\Workforce\Application\Actions\DeleteDriverContract;
use App\Domains\Workforce\Application\Actions\EndDriverContract;
use App\Domains\Workforce\Application\Actions\ListOwnersForNewContract;
use App\Domains\Workforce\Application\Data\EndDriverContractData;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Supprimer un contrat agent terminé défait sa fin (2026-10-21) : sans cela, sa
 * pause `agent_change` resterait ouverte et le véhicule ne figurerait plus dans aucune liste.
 */
class DriverContractUndoEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_an_ended_contract_frees_its_vehicle(): void
    {
        $vehicleContract = VehicleContract::factory()->create();
        $vehicleContract->vehicle->owner->assignRole(Role::firstOrCreate(['name' => 'proprietaire', 'guard_name' => 'web']));
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->create([
            'start_date' => now()->subDays(10)->toDateString(),
        ]);
        app(EndDriverContract::class)($contract, new EndDriverContractData(now()->toDateString(), 'demission'));

        app(DeleteDriverContract::class)($contract->refresh());

        $vehicle = $vehicleContract->vehicle->refresh();
        $this->assertFalse(VehiclePause::where('vehicle_id', $vehicle->id)->exists());
        $this->assertTrue((bool) $vehicle->is_active);

        $offered = collect(app(ListOwnersForNewContract::class)())
            ->flatMap(fn ($owner) => collect($owner->vehicles)->pluck('id'));
        $this->assertContains($vehicle->id, $offered->all());
    }

    public function test_deleting_an_ended_renewal_reopens_the_previous_agent_change(): void
    {
        // La reconduction avait fermé la veille de son début la pause de
        // l'agent précédent. La supprimer ne doit pas laisser un véhicule « Actif » sans agent.
        $vehicleContract = VehicleContract::factory()->create();
        $vehicle = $vehicleContract->vehicle;
        $previous = DriverContract::factory()->forVehicleContract($vehicleContract)->create([
            'status' => 'ended', 'start_date' => '2026-06-01', 'end_date' => '2026-09-30',
        ]);
        $previousChange = VehiclePause::factory()->forContract($vehicleContract)->create([
            'driver_contract_id' => $previous->id, 'reason_type' => 'agent_change', 'is_auto' => true,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-09',
        ]);
        $renewal = DriverContract::factory()->forVehicleContract($vehicleContract)->create([
            'status' => 'ended', 'start_date' => '2026-10-10', 'end_date' => '2026-10-15',
        ]);
        VehiclePause::factory()->forContract($vehicleContract)->create([
            'driver_contract_id' => $renewal->id, 'reason_type' => 'agent_change', 'is_auto' => true,
            'start_date' => '2026-10-16', 'end_date' => null,
        ]);
        $vehicle->update(['is_active' => false]);

        app(DeleteDriverContract::class)($renewal);

        $this->assertNull($previousChange->refresh()->end_date);
        $this->assertFalse((bool) $vehicle->refresh()->is_active);
        $this->assertSame($previousChange->id, $vehicle->activePause?->id);
    }

    public function test_a_contract_reopened_meanwhile_is_not_deleted(): void
    {
        // Le modèle tenu par l'appelant dit « terminé », la base dit « actif » (réouverture
        // concurrente) : la suppression relit sous verrou et refuse.
        $contract = DriverContract::factory()->create(['status' => 'ended', 'end_date' => now()->subDay()->toDateString()]);
        DriverContract::whereKey($contract->id)->update(['status' => 'active', 'end_date' => null]);

        try {
            app(DeleteDriverContract::class)($contract);
            $this->fail('Refus attendu.');
        } catch (ApiException $e) {
            $this->assertSame('DRIVER_CONTRACT_ACTIVE', $e->errorCode);
        }
        $this->assertNotNull(DriverContract::find($contract->id));
    }
}
