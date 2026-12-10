<?php

namespace Tests\Feature\Fleet;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** La liste et la fiche des contrats propriétaire-véhicule — ex-`pages.admin.contracts.owner*`. */
class AdminVehicleContractsReadApiTest extends TestCase
{
    use RefreshDatabase;

    private function login(array $permissions): string
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');
    }

    private function asBearer(string $token): self
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_the_list_requires_view_contracts(): void
    {
        $this->asBearer($this->login(['manage-contracts']))
            ->getJson('/api/v1/admin/vehicle-contracts')
            ->assertForbidden();
    }

    public function test_the_list_counts_completed_net_payments_and_announces_what_is_possible(): void
    {
        $vehicle = Vehicle::factory()->create();
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['total_amount' => 10_000]);
        Payment::factory()->create(['vehicle_contract_id' => $contract->id, 'amount' => 7_000, 'net_amount' => 6_000]);
        Payment::factory()->status('failed')->create(['vehicle_contract_id' => $contract->id, 'net_amount' => 9_000]);
        DriverContract::factory()->forVehicleContract($contract)->create();

        $finished = VehicleContract::factory()->completed()->create(['total_amount' => 5_000]);
        Payment::factory()->create(['vehicle_contract_id' => $finished->id, 'net_amount' => 6_000]);

        $untouched = VehicleContract::factory()->completed()->create();

        $response = $this->asBearer($this->login(['view-contracts']))
            ->getJson('/api/v1/admin/vehicle-contracts')
            ->assertOk();

        $rows = collect($response->json('contracts'))->keyBy('id');

        $active = $rows[$contract->id];
        $this->assertEquals(6_000, $active['total_paid']);
        $this->assertEquals(4_000, $active['remaining']);
        $this->assertSame(60, $active['progress_percent']);
        $this->assertSame($vehicle->vehicle_number, $active['vehicle']['vehicle_number']);
        // Un agent actif sur le véhicule : le service refuserait la modification.
        $this->assertFalse($active['is_editable']);
        $this->assertFalse($active['is_deletable']);

        $this->assertEquals(1_000, $rows[$finished->id]['surplus']);
        $this->assertEquals(0, $rows[$finished->id]['remaining']);
        $this->assertFalse($rows[$finished->id]['is_deletable']);

        $this->assertTrue($rows[$untouched->id]['is_editable']);
        $this->assertTrue($rows[$untouched->id]['is_deletable']);
    }

    /** Paginée et triée côté serveur depuis le 2026-09-28. */
    public function test_the_list_is_paginated_and_sorted_by_the_server(): void
    {
        $token = $this->login(['view-contracts']);
        foreach (range(1, 26) as $n) {
            VehicleContract::factory()->create(['total_amount' => 1000000 + $n, 'status' => 'completed']);
        }

        $this->asBearer($token)->getJson('/api/v1/admin/vehicle-contracts?sort=-total_amount')
            ->assertOk()
            ->assertJsonCount(25, 'contracts')
            ->assertJsonPath('contracts.0.total_amount', 1000026)
            ->assertJsonPath('pagination.last_page', 2);

        $this->asBearer($token)->getJson('/api/v1/admin/vehicle-contracts?sort=owner_id')->assertStatus(400);
    }

    public function test_available_vehicles_have_an_owner_and_no_active_contract(): void
    {
        $free = Vehicle::factory()->create();
        $underContract = Vehicle::factory()->create();
        VehicleContract::factory()->forVehicle($underContract)->create();
        $ownerless = Vehicle::factory()->create(['owner_id' => null]);
        $inactive = Vehicle::factory()->create(['is_active' => false]);

        $ids = collect($this->asBearer($this->login(['view-contracts']))
            ->getJson('/api/v1/admin/vehicle-contracts')
            ->assertOk()
            ->json('available_vehicles'))->pluck('id');

        $this->assertContains($free->id, $ids);
        $this->assertNotContains($underContract->id, $ids);
        $this->assertNotContains($ownerless->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
    }

    public function test_the_detail_shows_history_current_driver_and_monthly_totals(): void
    {
        $contract = VehicleContract::factory()->create();

        $driverUser = User::factory()->profil(Profil::Driver)->create(['name' => 'Koffi Agent']);
        $driver = Driver::factory()->create(['user_id' => $driverUser->id]);
        DriverContract::factory()->forVehicleContract($contract)->create([
            'driver_id' => $driver->id,
            'start_date' => '2026-05-01',
        ]);
        DriverContract::factory()->forVehicleContract($contract)->create([
            'status' => 'ended',
            'start_date' => '2026-01-01',
            'end_date' => '2026-04-30',
            'end_reason' => 'Démission',
        ]);

        Payment::factory()->onDay('2026-08-03')->create(['vehicle_contract_id' => $contract->id, 'net_amount' => 5_000]);
        Payment::factory()->onDay('2026-08-20')->create(['vehicle_contract_id' => $contract->id, 'net_amount' => 1_000]);
        Payment::factory()->onDay('2026-07-10')->create(['vehicle_contract_id' => $contract->id, 'net_amount' => 2_000]);
        // Défaut corrigé : un paiement annulé entrait dans les totaux mensuels.
        Payment::factory()->onDay('2026-08-21')->status('cancelled')->create(['vehicle_contract_id' => $contract->id, 'net_amount' => 50_000]);

        VehiclePause::factory()->create([
            'vehicle_id' => $contract->vehicle_id,
            'vehicle_contract_id' => $contract->id,
        ]);

        $response = $this->asBearer($this->login(['view-contracts']))
            ->getJson("/api/v1/admin/vehicle-contracts/{$contract->id}")
            ->assertOk()
            ->assertJsonPath('contract.id', $contract->id)
            ->assertJsonPath('current_driver.id', $driver->id)
            ->assertJsonPath('current_driver.name', 'Koffi Agent')
            ->assertJsonPath('current_driver_since', '2026-05-01')
            ->assertJsonPath('payments_count', 4)
            ->assertJsonCount(2, 'driver_contracts')
            ->assertJsonPath('driver_contracts.0.status', 'active')
            ->assertJsonPath('driver_contracts.1.end_reason', 'Démission')
            ->assertJsonCount(1, 'pauses');

        $this->assertEquals(
            [['month' => '2026-08', 'total' => 6_000], ['month' => '2026-07', 'total' => 2_000]],
            $response->json('payments_by_month'),
        );
    }

    /**
     * Une pause d'agent saisie après coup n'a pas de pause véhicule : la fiche la
     * manquait, comme l'historique du propriétaire (défaut du 2026-10-05). Les pauses de
     * tous les agents du contrat comptent, celles d'un autre contrat non.
     */
    public function test_the_detail_lists_agent_pauses_that_have_no_vehicle_pause(): void
    {
        $contract = VehicleContract::factory()->create();
        $current = DriverContract::factory()->forVehicleContract($contract)->create();
        $former = DriverContract::factory()->forVehicleContract($contract)->create(['status' => 'ended']);

        $autoPause = VehiclePause::factory()->forContract($contract)->create([
            'driver_contract_id' => $current->id,
            'start_date' => '2026-08-03', 'end_date' => '2026-08-04',
            'reason_type' => 'agent_leave', 'is_auto' => true,
        ]);
        LeaveRequest::factory()->create([
            'driver_id' => $current->driver_id, 'driver_contract_id' => $current->id,
            'start_date' => '2026-08-03', 'end_date' => '2026-08-04', 'vehicle_pause_id' => $autoPause->id,
        ]);
        $historical = LeaveRequest::factory()->create([
            'driver_id' => $former->driver_id, 'driver_contract_id' => $former->id,
            'start_date' => '2026-06-10', 'end_date' => '2026-06-11',
        ]);
        $elsewhere = DriverContract::factory()->create();
        LeaveRequest::factory()->create([
            'driver_id' => $elsewhere->driver_id, 'driver_contract_id' => $elsewhere->id,
            'start_date' => '2026-07-01', 'end_date' => '2026-07-02',
        ]);

        $this->asBearer($this->login(['view-contracts']))
            ->getJson("/api/v1/admin/vehicle-contracts/{$contract->id}")
            ->assertOk()
            ->assertJsonCount(2, 'pauses')
            ->assertJsonPath('pauses.0.id', $autoPause->id)
            ->assertJsonPath('pauses.1.id', $historical->id)
            ->assertJsonPath('pauses.1.reason_type', 'agent_leave')
            ->assertJsonPath('pauses.1.reason_notes', null)
            ->assertJsonPath('pauses.1.is_auto', true);
    }

    public function test_an_unknown_contract_is_a_404(): void
    {
        $this->asBearer($this->login(['view-contracts']))
            ->getJson('/api/v1/admin/vehicle-contracts/'.fake()->uuid())
            ->assertNotFound();
    }

    public function test_the_detail_shows_the_two_targets_from_the_last_validated_sheet(): void
    {
        // Les cumuls à la place d'une date de fin.
        $contract = VehicleContract::factory()->create([
            'total_amount' => 3_600_000, 'contract_months' => 24,
            'unlimited_internet' => 5_000, 'spotify_premium' => 2_500, 'manager_remuneration' => 20_000,
            'revenue_reached_month' => '2028-03-01', 'charges_reached_month' => '2028-03-01',
        ]);
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2028-03-01', 'figures' => ['cumulative_revenue' => 3_610_000, 'cumulative_charges' => 660_000, 'worked_months' => 25],
        ]);

        $response = $this->asBearer($this->login(['view-contracts']))
            ->getJson("/api/v1/admin/vehicle-contracts/{$contract->id}")
            ->assertOk()
            ->assertJsonPath('contract.ready_to_settle', true)
            ->assertJsonPath('progress.worked_months', 25)
            ->assertJsonPath('progress.contract_months', 24)
            ->assertJsonPath('progress.last_statement_month', '2028-03')
            ->assertJsonPath('progress.revenue_reached_month', '2028-03');
        $this->assertEquals(3_610_000, $response->json('progress.revenue_cumulative'));
        $this->assertEquals(3_600_000, $response->json('progress.revenue_target'));
        $this->assertEquals(660_000, $response->json('progress.charges_cumulative'));
        $this->assertEquals(660_000, $response->json('progress.charges_target'));
    }

    public function test_without_a_validated_sheet_the_targets_start_at_zero(): void
    {
        $contract = VehicleContract::factory()->create();

        $response = $this->asBearer($this->login(['view-contracts']))
            ->getJson("/api/v1/admin/vehicle-contracts/{$contract->id}")
            ->assertOk()
            ->assertJsonPath('contract.ready_to_settle', false)
            ->assertJsonPath('progress.last_statement_month', null);
        $this->assertEquals(0, $response->json('progress.revenue_cumulative'));
    }

    public function test_the_list_flags_contracts_ready_to_settle(): void
    {
        $ready = VehicleContract::factory()->create(['revenue_reached_month' => '2028-03-01', 'charges_reached_month' => '2028-02-01']);
        VehicleContract::factory()->create(['revenue_reached_month' => '2028-03-01']);

        $rows = collect($this->asBearer($this->login(['view-contracts']))->getJson('/api/v1/admin/vehicle-contracts')->assertOk()->json('contracts'))
            ->keyBy('id');

        $this->assertTrue($rows[$ready->id]['ready_to_settle']);
        $this->assertSame(1, $rows->where('ready_to_settle', true)->count());
    }

    /** Correctif du 2026-10-12 : les deux cumuls dans la liste, d'après la dernière fiche validée. */
    public function test_the_list_shows_both_cumulatives_from_the_last_validated_sheet(): void
    {
        $contract = VehicleContract::factory()->create([
            'total_amount' => 1_000_000, 'contract_months' => 10,
            'unlimited_internet' => 5_000, 'spotify_premium' => 0, 'manager_remuneration' => 15_000,
        ]);
        $sheet = fn (string $month, string $status, float $revenue, float $charges) => \App\Domains\Finance\Domain\Models\RemunerationStatement::factory()
            ->{$status === 'validated' ? 'validated' : 'cancelled'}()
            ->create(['vehicle_contract_id' => $contract->id, 'month' => $month, 'figures' => ['cumulative_revenue' => $revenue, 'cumulative_charges' => $charges]]);
        $sheet('2028-01-01', 'validated', 300_000, 40_000);
        $sheet('2028-02-01', 'validated', 450_000, 120_000);
        $sheet('2028-03-01', 'cancelled', 900_000, 200_000);
        $fresh = VehicleContract::factory()->create();

        $rows = collect($this->asBearer($this->login(['view-contracts']))->getJson('/api/v1/admin/vehicle-contracts')->assertOk()->json('contracts'))
            ->keyBy('id');

        $this->assertSame(45, $rows[$contract->id]['revenue_percent']);
        $this->assertSame(60, $rows[$contract->id]['charges_percent']);
        $this->assertSame(0, $rows[$fresh->id]['revenue_percent']);
    }
}
