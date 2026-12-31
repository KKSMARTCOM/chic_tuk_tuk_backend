<?php

namespace Tests\Feature\Finance;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Workforce\Domain\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** GET /api/v1/admin/dashboard/finance : les quatre montants du tableau de bord. */
class FinanceDashboardApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/finance';

    private const ALL = ['view-dashboard', 'view-payments', 'view-commissions', 'view-disbursements', 'view-bookings'];

    private VehicleContract $contract;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 10:00:00');
        $this->contract = VehicleContract::factory()->create(['start_date' => '2026-05-04']);
        $this->driver = Driver::factory()->create();
    }

    public function test_les_totaux_depuis_le_debut_sont_ceux_des_pages(): void
    {
        $this->seedYear();

        $response = $this->getAs($this->adminToken(self::ALL), self::PATH)->assertOk()
            ->assertJsonPath('from', '2026-05-04')->assertJsonPath('to', '2026-12-28')->assertJsonPath('first_day', '2026-05-04');
        $measures = $this->measures($response);

        $this->assertSame(['contract_payments', 'commissions', 'rides', 'disbursements'], $measures->keys()->all());
        $this->assertEquals(Payment::where('payment_type', 'contract')->where('status', 'completed')->sum('amount'), $measures['contract_payments']['total']);
        $this->assertEquals(Payment::where('payment_type', 'commission')->where('status', 'completed')->sum('amount'), $measures['commissions']['total']);
        $this->assertEquals(Booking::where('status', 'completed')->sum('base_price'), $measures['rides']['total']);
        $this->assertEquals(OwnerDisbursement::where('status', 'recorded')->sum('amount'), $measures['disbursements']['total']);
        foreach ($measures as $measure) {
            $this->assertGreaterThan(0, $measure['total'], $measure['key']);
            $this->assertEquals($measure['total'], collect($measure['points'])->sum('amount'), $measure['key']);
            $this->assertNull($measure['previous'], $measure['key']);
        }
        $this->assertSame(['week', 'week', 'week', 'month'], $measures->pluck('granularity')->all());
        $this->snapshot('dashboard-responses', 'finance', $response);
    }

    public function test_le_montant_est_celui_paye_par_l_agent(): void
    {
        $this->payment('2026-12-10', 'contract', ['amount' => 6500, 'net_amount' => 6259]);

        $this->assertEquals(6500, $this->read('?from=2026-12-01')['contract_payments']['total']);
    }

    public function test_un_paiement_du_de_fin_septembre_reste_en_septembre(): void
    {
        $this->payment('2026-09-30', 'contract', ['amount' => 6000, 'collected_on' => '2026-10-02']);
        $this->payment('2026-10-01', 'contract', ['amount' => 7000, 'collected_on' => '2026-11-03']);

        $this->assertEquals(6000, $this->read('?from=2026-09-01&to=2026-09-30')['contract_payments']['total']);
        $this->assertEquals(0, $this->read('?from=2026-10-01&to=2026-10-31')['contract_payments']['total']);
        $this->assertEquals(7000, $this->read('?from=2026-11-01&to=2026-11-30')['contract_payments']['total']);
    }

    public function test_la_periode_d_avant_se_lit_aux_dates_demandees(): void
    {
        $this->payment('2026-11-28', 'contract', ['amount' => 6000]);
        $this->payment('2026-11-29', 'contract', ['amount' => 9000]);
        $this->payment('2026-12-01', 'contract', ['amount' => 7000]);

        $measure = $this->read('?from=2026-12-01&to=2026-12-28&previous_from=2026-11-01&previous_to=2026-11-28')['contract_payments'];

        $this->assertEquals(7000, $measure['total']);
        $this->assertEquals(6000, $measure['previous']);
    }

    public function test_une_periode_d_avant_incomplete_vaut_null(): void
    {
        $measures = $this->read('?from=2026-06-01&to=2026-06-30&previous_from=2026-05-01&previous_to=2026-05-31');

        // Le premier contrat commence le 4 mai : du 1er au 31 mai n'est pas une période entière…
        $this->assertNull($measures['contract_payments']['previous']);
        // … sauf pour les versements, lus par mois entiers.
        $this->assertEquals(0, $measures['disbursements']['previous']);
        $this->assertNotNull($measures['disbursements']['previous']);
    }

    public function test_les_versements_comptent_des_mois_entiers(): void
    {
        $this->disbursement('2026-12-02', 50_000);
        $this->disbursement('2026-12-20', 20_000);
        $this->disbursement('2026-11-27', 30_000);
        $this->disbursement('2026-12-03', 90_000, 'cancelled');

        $measure = $this->read('?from=2026-12-10&to=2026-12-16&previous_from=2026-12-03&previous_to=2026-12-09')['disbursements'];

        $this->assertEquals(70_000, $measure['total']);
        $this->assertEquals(30_000, $measure['previous']);
        $this->assertCount(1, $measure['points']);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$measure['points'][0]['start'], $measure['points'][0]['end']]);
    }

    public function test_le_premier_janvier_rend_un_seul_point(): void
    {
        Carbon::setTestNow('2027-01-01 09:00:00');

        $measures = $this->read('?from=2027-01-01&to=2027-01-01&previous_from=2026-01-01&previous_to=2026-01-01');

        foreach ($measures as $measure) {
            $this->assertCount(1, $measure['points'], $measure['key']);
            $this->assertEquals(0, $measure['total'], $measure['key']);
        }
        $this->assertNull($measures['contract_payments']['previous']);
        // Un mois entier, décembre : la comparaison des versements existe.
        $this->assertNotNull($measures['disbursements']['previous']);
    }

    /** @return array<string, array{list<string>, list<string>}> */
    public static function droits(): array
    {
        return [
            'paiements' => [['view-payments'], ['contract_payments']],
            'commissions' => [['view-commissions'], ['commissions']],
            'versements' => [['view-disbursements'], ['disbursements']],
            'réservations seules : aucun montant' => [['view-bookings'], []],
            'réservations et paiements' => [['view-bookings', 'view-payments'], ['contract_payments', 'rides']],
            'rien' => [[], []],
        ];
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $expected
     */
    #[DataProvider('droits')]
    public function test_chaque_montant_suit_sa_permission(array $permissions, array $expected): void
    {
        $this->seedYear();

        $response = $this->getAs($this->adminToken(['view-dashboard', ...$permissions]), self::PATH)->assertOk();

        $this->assertSame($expected, $this->measures($response)->keys()->all());
        foreach (array_diff(['contract_payments', 'commissions', 'rides', 'disbursements'], $expected) as $hidden) {
            $this->assertStringNotContainsString($hidden, $response->getContent());
        }
    }

    public function test_sans_view_dashboard_la_lecture_est_refusee(): void
    {
        $this->getJson('/api/v1'.self::PATH)->assertUnauthorized();
        $this->getAs($this->adminToken(['view-payments']), self::PATH)->assertForbidden();
    }

    public function test_une_seule_date_d_avant_est_refusee(): void
    {
        $token = $this->adminToken(self::ALL);

        $this->getAs($token, self::PATH.'?from=2026-12-01&previous_from=2026-11-01')->assertUnprocessable();
        $this->getAs($token, self::PATH.'?from=2026-12-01&previous_from=2026-11-30&previous_to=2026-11-01')->assertUnprocessable();
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $token = $this->adminToken(self::ALL);
        $this->seedYear();
        $before = $this->countQueries($token, self::PATH);
        foreach (range(1, 20) as $n) {
            $this->payment('2026-11-'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'contract');
        }

        $this->assertSame($before, $this->countQueries($token, self::PATH));
    }

    private function seedYear(): void
    {
        $this->payment('2026-06-15', 'contract', ['amount' => 6112]);
        $this->payment('2026-12-28', 'contract', ['amount' => 6112]);
        $this->payment('2026-12-21', 'contract', ['amount' => 4000, 'status' => 'pending']);
        $this->payment('2026-12-22', 'contract', ['amount' => 3000, 'status' => 'cancelled']);
        $this->payment('2026-07-10', 'commission', ['amount' => 750]);
        $this->payment('2026-07-11', 'subscription_revenue', ['amount' => 900]);
        Booking::factory()->completed($this->driver)->create(['base_price' => 2500, 'total_price' => 5000, 'completed_at' => '2026-08-01 12:00:00']);
        Booking::factory()->completed($this->driver)->create(['base_price' => 1500, 'completed_at' => null, 'pickup_date' => '2026-08-02']);
        Booking::factory()->create(['base_price' => 9000]);
        $this->disbursement('2026-08-05', 80_000);
        $this->disbursement('2026-08-06', 10_000, 'cancelled');
    }

    /** @param  array<string, mixed>  $values */
    private function payment(string $day, string $type, array $values = []): Payment
    {
        return Payment::factory()->onDay($day)->create([
            'driver_id' => $this->driver->id, 'vehicle_contract_id' => $this->contract->id, 'payment_type' => $type, ...$values,
        ]);
    }

    private function disbursement(string $day, int $amount, string $status = 'recorded'): void
    {
        OwnerDisbursement::create(['vehicle_contract_id' => $this->contract->id, 'paid_on' => $day, 'amount' => $amount, 'method' => 'mobile_money', 'status' => $status]);
    }

    /** @return Collection<string, array<string, mixed>> */
    private function read(string $query): Collection
    {
        return $this->measures($this->getAs($this->adminToken(self::ALL), self::PATH.$query)->assertOk());
    }

    /** @return Collection<string, array<string, mixed>> */
    private function measures(TestResponse $response): Collection
    {
        return collect($response->json('measures'))->keyBy('key');
    }
}
