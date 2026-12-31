<?php

namespace Tests\Feature\Fleet;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** GET /api/v1/admin/dashboard/vehicles : la carte des véhicules. Horloge au jeudi 31 décembre 2026. */
class VehicleDashboardApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/vehicles';

    private const ALL = ['view-dashboard', 'view-vehicles', 'view-payments', 'view-drivers', 'view-owners', 'view-contracts'];

    /** Les dix derniers jours ouvrés avant le 31 décembre. */
    private const DAYS = ['2026-12-17', '2026-12-18', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29', '2026-12-30'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 10:00:00');
    }

    // ----- États ---------------------------------------------------------------

    public function test_un_vehicule_qui_roule_est_actif(): void
    {
        [$contract, $driver] = $this->running('T-0001');
        foreach (self::DAYS as $day) {
            $this->payment($contract, $driver, $day);
        }
        $this->payment($contract, $driver, '2026-11-02', 'pending', 6500);

        $response = $this->getAs($this->adminToken(self::ALL), self::PATH)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.vehicle_number', 'T-0001')
            ->assertJsonPath('0.state', 'active')
            ->assertJsonPath('0.driver', ['id' => $driver->id, 'name' => 'Agent T-0001'])
            ->assertJsonPath('0.driver_since', '2026-08-03')->assertJsonPath('0.driver_planned', false)
            ->assertJsonPath('0.owner.name', 'Propriétaire T-0001')
            ->assertJsonPath('0.internal', false)
            ->assertJsonPath('0.pending_amount', 6500)
            ->assertJsonPath('0.stopped_days', null)
            ->assertJsonPath('0.contract', ['id' => $contract->id, 'months' => 24, 'worked_months' => 5, 'settled' => false])
            ->assertJsonPath('0.preparation', null);
        $this->assertSame(self::DAYS, array_column($response->json('0.days'), 'date'));
        $this->assertSame(['paid'], array_unique(array_column($response->json('0.days'), 'state')));
        $this->snapshot('dashboard-responses', 'vehicles', $response);
    }

    public function test_un_vehicule_dont_l_agent_est_parti_est_immobilise(): void
    {
        [$contract, $driver, $driverContract] = $this->running('T-0001');
        $driverContract->update(['status' => 'terminated', 'end_date' => '2026-12-22']);
        VehiclePause::factory()->forContract($contract)->ongoing()->create(['start_date' => '2026-12-23', 'reason_type' => 'agent_change']);
        $this->payment($contract, $driver, '2026-12-22');

        $vehicle = $this->first();

        $this->assertSame('immobilized', $vehicle['state']);
        $this->assertNull($vehicle['driver']);
        // Du mercredi 23 au jeudi 31 : sept jours ouvrés, aujourd'hui compris.
        $this->assertSame(7, $vehicle['stopped_days']);
        // À l'arrêt, le jour même est déjà connu.
        $this->assertSame(['date' => '2026-12-31', 'state' => 'immobilized'], last($vehicle['days']));
        $this->assertSame('paid', collect($vehicle['days'])->firstWhere('date', '2026-12-22')['state']);
        $this->assertSame('immobilized', collect($vehicle['days'])->firstWhere('date', '2026-12-23')['state']);
    }

    public function test_un_agent_deja_prevu_est_montre_sur_un_vehicule_immobilise(): void
    {
        [$contract, , $driverContract] = $this->running('T-0001');
        $driverContract->update(['status' => 'terminated', 'end_date' => '2026-12-22']);
        VehiclePause::factory()->forContract($contract)->ongoing()->create(['start_date' => '2026-12-23', 'reason_type' => 'agent_change']);
        DriverContract::factory()->forVehicleContract($contract)->provisional()->create(['driver_id' => $this->driver('Agent suivant')->id, 'start_date' => '2027-01-04']);

        $vehicle = $this->first();

        $this->assertSame('immobilized', $vehicle['state']);
        $this->assertSame('Agent suivant', $vehicle['driver']['name']);
        $this->assertTrue($vehicle['driver_planned']);
        $this->assertSame('2027-01-04', $vehicle['driver_since']);
    }

    public function test_une_pause_de_l_agent_ou_une_panne_met_en_pause(): void
    {
        [$first] = $this->running('T-0001');
        VehiclePause::factory()->forContract($first)->ongoing()->create(['start_date' => '2026-12-28', 'reason_type' => 'agent_leave']);
        [$second] = $this->running('T-0002');
        VehiclePause::factory()->forContract($second)->ongoing()->create(['start_date' => '2026-12-30', 'reason_type' => 'technical']);
        [$third] = $this->running('T-0003');
        VehiclePause::factory()->forContract($third)->create(['start_date' => '2026-12-21', 'end_date' => '2026-12-22', 'reason_type' => 'technical']);

        $vehicles = $this->read();

        $this->assertSame(['paused', 'paused', 'active'], array_column($vehicles, 'state'));
        $this->assertSame([4, 2, null], array_column($vehicles, 'stopped_days'));
        $this->assertSame('paused', collect($vehicles[2]['days'])->firstWhere('date', '2026-12-22')['state']);
    }

    public function test_un_vehicule_en_preparation_montre_ses_etapes(): void
    {
        $contract = $this->contract('T-0001', ['status' => 'pending', 'start_date' => null]);
        VehicleContractPreparationStep::factory()->done('2026-12-20')->create(['vehicle_contract_id' => $contract->id]);
        VehicleContractPreparationStep::factory()->create(['vehicle_contract_id' => $contract->id, 'position' => 2]);
        VehicleContractPreparationStep::factory()->agentArrival()->create(['vehicle_contract_id' => $contract->id]);

        $vehicle = $this->first();

        $this->assertSame('pending', $vehicle['state']);
        $this->assertSame(['done' => 1, 'total' => 3], $vehicle['preparation']);
        $this->assertNull($vehicle['days']);
        $this->assertSame(0, $vehicle['contract']['worked_months']);
    }

    public function test_un_vehicule_sans_contrat_n_apparait_que_s_il_est_en_service(): void
    {
        Vehicle::factory()->create(['vehicle_number' => 'T-0001']);
        Vehicle::factory()->create(['vehicle_number' => 'T-0002', 'is_active' => false]);
        $this->contract('T-0003', ['status' => 'cancelled']);

        $vehicles = $this->read();

        $this->assertSame(['T-0001', 'T-0003'], array_column($vehicles, 'vehicle_number'));
        $this->assertSame(['none', 'none'], array_column($vehicles, 'state'));
        $this->assertSame([null, null], array_column($vehicles, 'contract'));
    }

    public function test_un_contrat_solde_dont_l_agent_roule_encore_reste_actif(): void
    {
        [$contract, $driver] = $this->running('T-0001');
        $contract->update(['status' => 'completed', 'end_date' => '2026-12-15']);
        $this->payment($contract, $driver, '2026-12-30');
        // Soldé et sans agent : plus rien ne roule.
        $this->contract('T-0002', ['status' => 'completed', 'end_date' => '2026-12-15']);

        [$running, $stopped] = $this->read();

        $this->assertSame('active', $running['state']);
        $this->assertTrue($running['contract']['settled']);
        $this->assertSame('paid', last($running['days'])['state']);
        $this->assertSame('none', $stopped['state']);
        $this->assertNull($stopped['contract']);
    }

    public function test_un_vehicule_en_interne_n_a_pas_de_jours(): void
    {
        $contract = $this->contract('T-0001');
        $driver = $this->driver('Agent interne');
        InternalAssignment::factory()->create(['vehicle_contract_id' => $contract->id, 'driver_id' => $driver->id, 'start_date' => '2026-12-09']);

        $vehicle = $this->first();

        $this->assertSame('active', $vehicle['state']);
        $this->assertTrue($vehicle['internal']);
        $this->assertSame(['id' => $driver->id, 'name' => 'Agent interne'], $vehicle['driver']);
        $this->assertSame('2026-12-09', $vehicle['driver_since']);
        $this->assertNull($vehicle['days']);
    }

    // ----- Jours ---------------------------------------------------------------

    public function test_chaque_jour_ouvre_a_sa_case(): void
    {
        $contract = $this->contract('T-0001');
        $driver = $this->driver('Agent Test');
        DriverContract::factory()->forVehicleContract($contract)->create(['driver_id' => $driver->id, 'start_date' => '2026-12-18']);
        $this->payment($contract, $driver, '2026-12-18');
        $this->payment($contract, $driver, '2026-12-21', 'pending');
        $this->payment($contract, $driver, '2026-12-22', 'cancelled');
        // Un paiement annulé puis refait : c'est le bon qui compte.
        $this->payment($contract, $driver, '2026-12-23', 'cancelled');
        $this->payment($contract, $driver, '2026-12-23');
        // Une pause saisie après coup n'a pas de pause véhicule.
        LeaveRequest::factory()->create(['driver_id' => $driver->id, 'driver_contract_id' => DriverContract::value('id'), 'start_date' => '2026-12-24', 'end_date' => '2026-12-25']);
        $this->payment($contract, $driver, '2026-12-28');
        // Ni paiement ni pause le 29 : la génération a manqué.
        $this->payment($contract, $driver, '2026-12-30', 'failed');

        $this->assertSame([
            '2026-12-17' => 'not_started', '2026-12-18' => 'paid', '2026-12-21' => 'pending', '2026-12-22' => 'cancelled',
            '2026-12-23' => 'paid', '2026-12-24' => 'paused', '2026-12-25' => 'paused', '2026-12-28' => 'paid',
            '2026-12-29' => 'missing', '2026-12-30' => 'missing',
        ], collect($this->first()['days'])->pluck('state', 'date')->all());
    }

    public function test_le_jour_meme_n_a_sa_case_qu_apres_la_generation(): void
    {
        [$contract, $driver] = $this->running('T-0001');
        $this->assertSame('2026-12-30', last($this->first()['days'])['date']);

        $this->payment($contract, $driver, '2026-12-31', 'pending');
        $days = $this->first()['days'];

        $this->assertSame(['date' => '2026-12-31', 'state' => 'pending'], last($days));
        $this->assertCount(10, $days);
    }

    public function test_un_lundi_les_jours_ouvres_sautent_le_week_end(): void
    {
        Carbon::setTestNow('2026-12-28 10:00:00');
        $this->running('T-0001');

        $this->assertSame('2026-12-25', last($this->first()['days'])['date']);
    }

    // ----- Droits --------------------------------------------------------------

    public function test_la_carte_sans_view_payments_ne_porte_aucun_paiement(): void
    {
        [$contract, $driver] = $this->running('T-0001');
        $this->payment($contract, $driver, '2026-12-30', 'pending', 6543);

        $response = $this->getAs($this->adminToken(['view-dashboard', 'view-vehicles']), self::PATH)->assertOk()
            ->assertJsonPath('0.days', null)->assertJsonPath('0.pending_amount', null)
            // Les noms restent, sans l'identifiant qui ouvrirait la fiche.
            ->assertJsonPath('0.driver', ['id' => null, 'name' => 'Agent T-0001'])
            ->assertJsonPath('0.owner', ['id' => null, 'name' => 'Propriétaire T-0001'])
            ->assertJsonPath('0.contract.id', null);
        $this->assertStringNotContainsString('6543', $response->getContent());
    }

    public function test_il_faut_les_deux_permissions(): void
    {
        $this->getAs($this->adminToken(['view-dashboard']), self::PATH)->assertForbidden();
        $this->getAs($this->adminToken(['view-vehicles']), self::PATH)->assertForbidden();
    }

    public function test_le_nombre_de_requetes_est_le_meme_avec_5_et_50_vehicules(): void
    {
        $token = $this->adminToken(self::ALL);
        $this->seedFleet(1, 5);
        $before = $this->countQueries($token, self::PATH);
        $this->seedFleet(6, 50);

        $this->assertSame($before, $this->countQueries($token, self::PATH));
        $this->getAs($token, self::PATH)->assertJsonCount(50);
    }

    /** Un véhicule sur cinq en pause, soldé, en préparation, en interne ou en route. */
    private function seedFleet(int $from, int $to): void
    {
        foreach (range($from, $to) as $n) {
            $number = sprintf('T-%04d', $n);
            if ($n % 5 === 0) {
                VehicleContractPreparationStep::factory()->create(['vehicle_contract_id' => $this->contract($number, ['status' => 'pending', 'start_date' => null])->id]);
            } elseif ($n % 5 === 1) {
                InternalAssignment::factory()->create(['vehicle_contract_id' => $this->contract($number)->id, 'driver_id' => $this->driver("Agent {$n}")->id]);
            } else {
                [$contract, $driver] = $this->running($number);
                $this->payment($contract, $driver, '2026-12-30');
                match ($n % 5) {
                    2 => VehiclePause::factory()->forContract($contract)->ongoing()->create(['start_date' => '2026-12-28']),
                    3 => $contract->update(['status' => 'completed', 'end_date' => '2026-12-15']),
                    default => null,
                };
            }
        }
    }

    /** @return array{VehicleContract, Driver, DriverContract} */
    private function running(string $number): array
    {
        $contract = $this->contract($number);
        $driver = $this->driver("Agent {$number}");

        return [$contract, $driver, DriverContract::factory()->forVehicleContract($contract)->create(['driver_id' => $driver->id, 'start_date' => '2026-08-03'])];
    }

    /** @param  array<string, mixed>  $values */
    private function contract(string $number, array $values = []): VehicleContract
    {
        $owner = User::factory()->profil(Profil::Owner)->create(['name' => "Propriétaire {$number}"]);
        $vehicle = Vehicle::factory()->create(['vehicle_number' => $number, 'owner_id' => $owner->id]);

        return VehicleContract::factory()->forVehicle($vehicle)->create(['start_date' => '2026-08-03', ...$values]);
    }

    private function driver(string $name): Driver
    {
        return Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
    }

    private function payment(VehicleContract $contract, Driver $driver, string $day, string $status = 'completed', int $amount = 6112): void
    {
        Payment::factory()->onDay($day)->status($status)->create(['vehicle_contract_id' => $contract->id, 'driver_id' => $driver->id, 'amount' => $amount]);
    }

    /** @return list<array<string, mixed>> */
    private function read(): array
    {
        return $this->getAs($this->adminToken(self::ALL), self::PATH)->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function first(): array
    {
        return $this->read()[0];
    }
}
