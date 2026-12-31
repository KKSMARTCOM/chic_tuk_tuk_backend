<?php

namespace Tests\Feature\Workforce;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Application\Actions\BuildDriverSituation;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** GET /api/v1/admin/dashboard/drivers : les agents du tableau de bord. Horloge au jeudi 31 décembre 2026. */
class DriverDashboardApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/drivers';

    private const ALL = ['view-dashboard', 'view-drivers', 'view-vehicles', 'view-bookings', 'view-commissions', 'view-payments'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 10:00:00');
    }

    // ----- États ---------------------------------------------------------------

    public function test_un_agent_sous_contrat_est_disponible(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        // Une course acceptée n'est pas une course démarrée.
        Booking::factory()->confirmed($driver)->create();
        // Une pause à venir ou déjà finie ne l'arrête pas.
        LeaveRequest::factory()->ongoing()->create(['driver_id' => $driver->id, 'start_date' => '2027-01-04']);
        LeaveRequest::factory()->create(['driver_id' => $driver->id, 'start_date' => '2026-12-14', 'end_date' => '2026-12-15']);

        $row = $this->only();

        $this->assertSame(['id' => $driver->id, 'name' => 'Agent Un'], ['id' => $row['id'], 'name' => $row['name']]);
        $this->assertSame(['available', true, false, 'T-0001'], [$row['state'], $row['under_contract'], $row['internal'], $row['vehicle']['name']]);
    }

    public function test_un_agent_en_course(): void
    {
        Booking::factory()->inProgress($this->underContract('Agent Un', 'T-0001'))->create();

        $this->assertSame('on_trip', $this->only()['state']);
    }

    public function test_un_agent_en_pause(): void
    {
        LeaveRequest::factory()->ongoing()->create(['driver_id' => $this->underContract('Agent Un', 'T-0001')->id, 'start_date' => '2026-12-31']);

        $this->assertSame('paused', $this->only()['state']);
    }

    public function test_un_agent_en_course_et_en_pause_est_en_course(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        LeaveRequest::factory()->ongoing()->create(['driver_id' => $driver->id, 'start_date' => '2026-12-30']);
        Booking::factory()->inProgress($driver)->create();

        $this->assertSame('on_trip', $this->only()['state']);
    }

    public function test_un_agent_dont_le_debut_n_est_pas_confirme_est_prevu(): void
    {
        DriverContract::factory()->forVehicleContract($this->contract('T-0001'))->provisional()->create(['driver_id' => $this->driver('Agent Un')->id, 'start_date' => '2027-01-04']);

        $row = $this->only();

        $this->assertSame(['planned', false, 'T-0001'], [$row['state'], $row['under_contract'], $row['vehicle']['name']]);
    }

    public function test_un_agent_sans_vehicule(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        $driver->activeDriverContract->update(['status' => 'terminated', 'end_date' => '2026-12-20']);

        $row = $this->only();

        $this->assertSame(['none', false, null], [$row['state'], $row['under_contract'], $row['vehicle']]);
    }

    /** Un agent de l'agence conduit sans contrat : il compte parmi les agents, pas parmi ceux sous contrat. */
    public function test_un_agent_gere_en_interne(): void
    {
        InternalAssignment::factory()->create(['vehicle_contract_id' => $this->contract('T-0001')->id, 'driver_id' => $this->driver('Agent Un')->id]);

        $row = $this->only();

        $this->assertSame(['available', false, true, 'T-0001'], [$row['state'], $row['under_contract'], $row['internal'], $row['vehicle']['name']]);
    }

    public function test_un_compte_desactive_n_est_pas_dans_le_tableau(): void
    {
        $this->underContract('Agent Un', 'T-0001');
        $this->underContract('Agent Deux', 'T-0002')->user->update(['is_active' => false]);

        $this->assertSame(['Agent Un'], array_column($this->read()['drivers'], 'name'));
    }

    // ----- Montants ------------------------------------------------------------

    public function test_les_montants_sont_ceux_de_la_fiche_agent(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        $this->ride($driver, 5000, 750, '2026-12-10 09:00:00');
        $this->ride($driver, 3000, 450, '2026-11-02 09:00:00');
        $this->payment($driver, 'commission', 'completed', 500);
        $this->payment($driver, 'commission', 'pending', 200);
        $this->payment($driver, 'contract', 'pending', 6500);
        $this->payment($driver, 'contract', 'pending', 6500);
        $this->payment($driver, 'contract', 'completed', 6500);
        $sheet = app(BuildDriverSituation::class)($driver->id);

        $response = $this->getAs($this->adminToken(self::ALL), self::PATH)->assertOk();
        $row = $response->json('drivers.0');

        $this->assertEquals([$sheet->commissions->balance, $sheet->commissions->paid, $sheet->contract->pendingAmount], [$row['commissions_due'], $row['commissions_paid'], $row['pending_payments']]);
        $this->assertSame([700, 500, 13000], [$row['commissions_due'], $row['commissions_paid'], $row['pending_payments']]);
        $this->assertSame([2, 8000], [$row['rides'], $row['rides_amount']]);
        $this->snapshot('dashboard-responses', 'drivers', $response);
    }

    /** Courses et commissions payées suivent la période ; ce qui reste dû est toujours à ce jour. */
    public function test_la_periode_ne_borne_que_ce_qui_s_y_est_passe(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        $this->ride($driver, 5000, 750, '2026-12-10 09:00:00');
        $this->ride($driver, 3000, 450, '2026-11-02 09:00:00');
        $this->payment($driver, 'commission', 'completed', 500, '2026-11-20');
        $this->payment($driver, 'commission', 'completed', 100, '2026-12-20');
        $this->payment($driver, 'contract', 'pending', 6500, '2026-11-03');

        $december = $this->read('?from=2026-12-01&to=2026-12-31');

        $this->assertSame(['2026-12-01', '2026-12-31'], [$december['from'], $december['to']]);
        $row = $december['drivers'][0];
        $this->assertSame([1, 5000, 100, 600, 6500], [$row['rides'], $row['rides_amount'], $row['commissions_paid'], $row['commissions_due'], $row['pending_payments']]);
    }

    public function test_un_trop_paye_affiche_zero_du(): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        $this->ride($driver, 5000, 750, '2026-12-10 09:00:00');
        $this->payment($driver, 'commission', 'completed', 1000);

        $this->assertSame(0, $this->only()['commissions_due']);
    }

    public function test_un_agent_sans_activite_a_des_zeros(): void
    {
        $this->underContract('Agent Un', 'T-0001');

        $row = $this->only();

        $this->assertSame([0, 0, 0, 0, 0], [$row['rides'], $row['rides_amount'], $row['commissions_paid'], $row['commissions_due'], $row['pending_payments']]);
    }

    // ----- Droits --------------------------------------------------------------

    /** @return array<string, array{list<string>, list<string>}> les permissions, et les colonnes qui restent lisibles */
    public static function columns(): array
    {
        return [
            'aucune' => [[], []],
            'courses' => [['view-bookings'], ['rides']],
            'commissions' => [['view-commissions'], ['commissions_paid', 'commissions_due']],
            'paiements' => [['view-payments'], ['pending_payments']],
            'courses et versements' => [['view-bookings', 'view-disbursements'], ['rides', 'rides_amount']],
            'toutes' => [['view-bookings', 'view-commissions', 'view-payments'], ['rides', 'rides_amount', 'commissions_paid', 'commissions_due', 'pending_payments']],
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $visible
     */
    #[DataProvider('columns')]
    public function test_chaque_colonne_suit_sa_permission(array $permissions, array $visible): void
    {
        $driver = $this->underContract('Agent Un', 'T-0001');
        $this->ride($driver, 5000, 750, '2026-12-10 09:00:00');
        $this->payment($driver, 'contract', 'pending', 6500);

        $row = $this->getAs($this->adminToken(['view-dashboard', 'view-drivers', ...$permissions]), self::PATH)->assertOk()->json('drivers.0');

        $amounts = array_intersect_key($row, array_flip(['rides', 'rides_amount', 'commissions_paid', 'commissions_due', 'pending_payments']));
        $this->assertSame($visible, array_keys(array_filter($amounts, fn ($amount) => $amount !== null)));
        // Le véhicule reste nommé, sans de quoi ouvrir sa fiche.
        $this->assertSame(['id' => null, 'name' => 'T-0001'], $row['vehicle']);
    }

    public function test_il_faut_les_deux_permissions_et_une_periode_possible(): void
    {
        $this->getAs($this->adminToken(['view-dashboard']), self::PATH)->assertForbidden();
        $this->getAs($this->adminToken(['view-drivers']), self::PATH)->assertForbidden();
        $this->getAs($this->adminToken(self::ALL), self::PATH.'?from=2026-12-31&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_nombre_d_agents(): void
    {
        $token = $this->adminToken(self::ALL);
        $seed = function (int $from, int $to): void {
            foreach (range($from, $to) as $n) {
                $driver = $this->underContract("Agent {$n}", "T-{$n}");
                $this->ride($driver, 5000, 750, '2026-12-10 09:00:00');
                Booking::factory()->inProgress($driver)->create();
                LeaveRequest::factory()->ongoing()->create(['driver_id' => $driver->id]);
                InternalAssignment::factory()->create(['vehicle_contract_id' => $this->contract("I-{$n}")->id, 'driver_id' => $this->driver("Interne {$n}")->id]);
            }
        };
        $seed(1, 2);
        $before = $this->countQueries($token, self::PATH);
        $seed(3, 20);

        $this->assertSame($before, $this->countQueries($token, self::PATH));
        $this->getAs($token, self::PATH)->assertJsonCount(40, 'drivers');
    }

    // ----- Données -------------------------------------------------------------

    private function underContract(string $name, string $number): Driver
    {
        $driver = $this->driver($name);
        DriverContract::factory()->forVehicleContract($this->contract($number))->create(['driver_id' => $driver->id, 'start_date' => '2026-08-03']);

        return $driver;
    }

    private function contract(string $number): VehicleContract
    {
        $vehicle = Vehicle::factory()->create(['vehicle_number' => $number, 'owner_id' => User::factory()->profil(Profil::Owner)->create()->id]);

        return VehicleContract::factory()->forVehicle($vehicle)->create(['start_date' => '2026-08-03']);
    }

    private function driver(string $name): Driver
    {
        return Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
    }

    private function ride(Driver $driver, int $price, int $commission, string $completedAt): void
    {
        $booking = Booking::factory()->completed($driver)->create(['base_price' => $price, 'completed_at' => $completedAt]);
        Commission::create(['driver_id' => $driver->id, 'booking_id' => $booking->id, 'amount' => $commission, 'date' => substr($completedAt, 0, 10), 'status' => 'active']);
    }

    private function payment(Driver $driver, string $type, string $status, int $amount, string $day = '2026-12-15'): void
    {
        $contract = $driver->activeDriverContract;
        Payment::factory()->onDay($day)->status($status)->create([
            'driver_id' => $driver->id, 'payment_type' => $type, 'amount' => $amount,
            'vehicle_contract_id' => $type === 'contract' ? $contract->vehicle_contract_id : null,
            'driver_contract_id' => $type === 'contract' ? $contract->id : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function read(string $query = ''): array
    {
        return $this->getAs($this->adminToken(self::ALL), self::PATH.$query)->assertOk()->json();
    }

    /** @return array<string, mixed> */
    private function only(): array
    {
        $drivers = $this->read()['drivers'];
        $this->assertCount(1, $drivers);

        return $drivers[0];
    }
}
