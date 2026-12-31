<?php

namespace Tests\Feature\Finance;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Application\Actions\BuildDisbursementSummary;
use App\Domains\Finance\Application\Actions\BuildDriverSituation;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Actions\DeleteDriver;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** GET /api/v1/admin/dashboard/finance/{measure} : ce que montre l'onglet Finances pour un montant. */
class FinanceDashboardDetailApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/finance';

    private const ALL = ['view-dashboard', 'view-payments', 'view-commissions', 'view-disbursements', 'view-bookings', 'view-drivers', 'view-owners'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 10:00:00');
    }

    // ----- Paiements contractuels ----------------------------------------------

    public function test_les_paiements_en_attente_se_lisent_au_jour_du_et_par_agent(): void
    {
        [$driver, $contract] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->contractPayment($driver, $contract, '2026-11-02', 'pending', 6000);
        $this->contractPayment($driver, $contract, '2026-12-14', 'pending', 6500);
        $this->contractPayment($driver, $contract, '2026-12-15', 'completed', 7000);
        [$other] = $this->driverOnContract('Agent Test B', 'T-0002');
        $this->payment($other, 'commission', '2026-12-15', 'pending', 900);

        $response = $this->detail('contract_payments', '?from=2026-12-01');
        $response->assertJsonPath('views.0.key', 'pending')->assertJsonPath('views.0.total', 6500)
            ->assertJsonPath('remaining', 12500)
            ->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.id', $driver->id)->assertJsonPath('lines.0.name', 'Agent Test A')
            ->assertJsonPath('lines.0.vehicles', ['T-0001'])
            ->assertJsonPath('lines.0.count', 2)->assertJsonPath('lines.0.amount', 12500)->assertJsonPath('lines.0.due', null);
        $this->assertSame('2026-12-14', collect($response->json('views.0.points'))->firstWhere('amount', 6500)['start']);
        $this->snapshot('dashboard-responses', 'finance-detail', $response);
    }

    public function test_la_frise_couvre_toute_la_duree(): void
    {
        [$driver, $contract] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->contractPayment($driver, $contract, '2026-06-15', 'completed', 7000);

        $timeline = collect($this->detail('contract_payments', '?from=2026-12-21')->json('timeline'));

        $this->assertSame('2026-05-04', $timeline->first()['start']);
        $this->assertSame('2026-12-28', $timeline->last()['end']);
        $this->assertEquals(7000, $timeline->sum('amount'));
    }

    // ----- Commissions ---------------------------------------------------------

    public function test_le_du_d_un_agent_est_celui_de_sa_fiche(): void
    {
        foreach (['Agent Test A' => [1000, 250], 'Agent Test B' => [2000, 0], 'Agent Test C' => [600, 600]] as $name => [$generated, $paid]) {
            [$driver] = $this->driverOnContract($name, 'T-'.$generated);
            $this->commission($driver, $generated, '2026-12-10 09:00:00');
            $this->commission($driver, 9999, '2026-12-10 09:00:00', 'cancelled');
            if ($paid > 0) {
                $this->payment($driver, 'commission', '2026-12-15', 'completed', $paid);
            }
            $this->payment($driver, 'commission', '2026-12-16', 'pending', 50);
        }

        $detail = $this->detail('commissions', '?from=2026-12-01');

        $lines = collect($detail->json('lines'));
        $this->assertSame(['Agent Test B', 'Agent Test A', 'Agent Test C'], $lines->pluck('name')->all());
        foreach ($lines as $line) {
            $situation = app(BuildDriverSituation::class)($line['id'])->commissions;
            $this->assertEquals($situation->balance, $line['due'], $line['name']);
            $this->assertEquals($situation->paid, $line['amount'], $line['name']);
        }
        $detail->assertJsonPath('views.0.key', 'generated')->assertJsonPath('views.0.total', 3600)->assertJsonPath('remaining', 2750);
    }

    public function test_un_trop_paye_ne_reduit_pas_la_dette_des_autres(): void
    {
        [$over] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->commission($over, 1000, '2026-12-10 09:00:00');
        $this->payment($over, 'commission', '2026-12-11', 'completed', 1450);
        [$owing] = $this->driverOnContract('Agent Test B', 'T-0002');
        $this->commission($owing, 2000, '2026-12-10 09:00:00');
        $this->payment($owing, 'commission', '2026-12-11', 'completed', 500);

        $detail = $this->detail('commissions', '?from=2026-12-01');

        $this->assertEquals(1500, $detail->json('remaining'));
        $this->assertSame([$owing->id], collect($detail->json('lines'))->where('due', '>', 0)->pluck('id')->all());
        $this->assertEquals(0, collect($detail->json('lines'))->firstWhere('id', $over->id)['due']);
    }

    public function test_un_agent_desactive_qui_doit_encore_reste_dans_la_liste(): void
    {
        [$driver] = $this->driverOnContract('Agent Test A', 'T-0001');
        $driver->user->update(['is_active' => false]);
        $this->commission($driver, 1000, '2026-08-10 09:00:00');

        $this->detail('commissions', '?from=2026-12-01')
            ->assertJsonPath('lines.0.id', $driver->id)->assertJsonPath('lines.0.amount', 0)->assertJsonPath('lines.0.due', 1000);
    }

    public function test_une_commission_compte_au_jour_ou_la_course_se_termine(): void
    {
        [$driver] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->commission($driver, 750, '2026-11-30 23:30:00');

        $this->assertEquals(0, $this->detail('commissions', '?from=2026-11-01&to=2026-11-30')->json('views.0.total'));
        $this->assertEquals(750, $this->detail('commissions', '?from=2026-12-01&to=2026-12-01')->json('views.0.total'));
    }

    // ----- Courses terminées ---------------------------------------------------

    public function test_les_courses_simples_et_d_abonnement_font_le_total(): void
    {
        [$driver] = $this->driverOnContract('Agent Test A', 'T-0001');
        $done = Booking::factory()->completed($driver)->state(['completed_at' => '2026-12-10 09:00:00']);
        $simple = $done->create(['base_price' => 1000]);
        // Le retour d'une course simple a aussi une course parente : ce n'est pas un abonnement.
        $done->returnOf($simple)->create(['base_price' => 1200]);
        $parent = $done->subscriptionParent()->create(['base_price' => 5000]);
        $done->subscriptionChild($parent)->create(['base_price' => 5000]);
        $done->returnOf($parent)->create(['base_price' => 4000]);

        $detail = $this->detail('rides', '?from=2026-12-01');
        $views = collect($detail->json('views'))->pluck('total', 'key');

        $this->assertEquals(['simple' => 2200, 'subscription' => 14000], $views->all());
        $detail->assertJsonPath('remaining', null)
            ->assertJsonPath('lines.0.count', 5)->assertJsonPath('lines.0.amount', 16200)->assertJsonPath('lines.0.due', null);
    }

    public function test_les_courses_d_un_agent_supprime_gardent_leur_ligne(): void
    {
        [$driver] = $this->driverOnContract('Agent Test A', 'T-0001');
        [$gone] = $this->driverOnContract('Agent Test B', 'T-0002');
        Booking::factory()->completed($driver)->create(['completed_at' => '2026-12-10 09:00:00', 'base_price' => 5000]);
        Booking::factory()->completed($gone)->count(2)->create(['completed_at' => '2026-12-11 09:00:00', 'base_price' => 4000]);
        app(DeleteDriver::class)($gone);

        $lines = collect($this->detail('rides', '?from=2026-12-01')->json('lines'));

        $this->assertEquals([['Agent supprimé', null, 2, 8000], ['Agent Test A', $driver->id, 1, 5000]],
            $lines->map(fn (array $line) => [$line['name'], $line['id'], $line['count'], $line['amount']])->all());
        $total = collect($this->getAs($this->adminToken(self::ALL), self::PATH.'?from=2026-12-01')->json('measures'))->firstWhere('key', 'rides')['total'];
        $this->assertEquals($total, $lines->sum('amount'));
    }

    // ----- Versements ----------------------------------------------------------

    public function test_le_net_d_un_mois_est_celui_des_fiches_du_mois_d_avant(): void
    {
        [, $contract] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->statement($contract, '2026-10-01', 90_000);
        $this->statement($contract, '2026-11-01', 80_000);
        RemunerationStatement::factory()->create(['vehicle_contract_id' => $contract->id, 'month' => '2026-09-01']);

        $view = $this->detail('disbursements', '?from=2026-11-10&to=2026-12-28')->json('views.0');

        $this->assertSame('net', $view['key']);
        $this->assertSame([['2026-11-01', 90000], ['2026-12-01', 80000]], array_map(fn ($p) => [$p['start'], $p['amount']], $view['points']));
    }

    public function test_le_reste_a_verser_est_celui_des_versements(): void
    {
        [, $first] = $this->driverOnContract('Agent Test A', 'T-0001');
        [, $second] = $this->driverOnContract('Agent Test B', 'T-0002', $first->owner_id);
        [, $paid] = $this->driverOnContract('Agent Test C', 'T-0003');
        $this->statement($first, '2026-10-01', 90_000);
        $this->statement($second, '2026-10-01', 40_000);
        $this->statement($paid, '2026-10-01', 30_000);
        $this->disbursement($first, 50_000);
        $this->disbursement($first, 7_000, 'cancelled');
        $this->disbursement($paid, 30_000);

        $detail = $this->detail('disbursements', '?from=2026-12-01');

        $summary = app(BuildDisbursementSummary::class)(VehicleContract::pluck('id'));
        $this->assertEquals($summary->outstanding, $detail->json('remaining'));
        // Deux contrats à payer : l'écran ne peut pas choisir à la place de l'administrateur.
        $detail->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.id', $first->owner_id)
            ->assertJsonPath('lines.0.amount', 80000)->assertJsonPath('lines.0.contract_id', null)
            ->assertJsonPath('lines.0.vehicles', ['T-0001', 'T-0002']);

        $this->disbursement($second, 40_000);
        $this->detail('disbursements', '?from=2026-12-01')->assertJsonPath('lines.0.contract_id', $first->id)->assertJsonPath('lines.0.vehicles', ['T-0001']);
    }

    public function test_un_contrat_trop_verse_ne_reduit_pas_le_reste_des_autres(): void
    {
        [, $over] = $this->driverOnContract('Agent Test A', 'T-0001');
        [, $owed] = $this->driverOnContract('Agent Test B', 'T-0002');
        $this->statement($over, '2026-10-01', 10_000);
        $this->disbursement($over, 15_000);
        $this->statement($owed, '2026-10-01', 40_000);

        $this->detail('disbursements')->assertJsonPath('remaining', 40000)->assertJsonCount(1, 'lines');
    }

    // ----- Droits --------------------------------------------------------------

    /** @return array<string, array{string, list<string>}> */
    public static function refus(): array
    {
        return [
            'paiements' => ['contract_payments', ['view-commissions', 'view-disbursements', 'view-bookings']],
            'commissions' => ['commissions', ['view-payments', 'view-disbursements', 'view-bookings']],
            'courses sans permission d\'argent' => ['rides', ['view-bookings']],
            'courses sans voir les réservations' => ['rides', ['view-payments', 'view-commissions']],
            'versements' => ['disbursements', ['view-payments', 'view-commissions', 'view-bookings']],
        ];
    }

    /** @param  list<string>  $permissions */
    #[DataProvider('refus')]
    public function test_un_montant_non_permis_repond_403(string $measure, array $permissions): void
    {
        $this->getAs($this->adminToken(['view-dashboard', ...$permissions]), self::PATH.'/'.$measure)->assertForbidden();
    }

    public function test_un_montant_inconnu_repond_404(): void
    {
        $this->getAs($this->adminToken(self::ALL), self::PATH.'/salaires')->assertNotFound();
    }

    public function test_sans_droit_sur_la_fiche_le_nom_ne_porte_pas_d_identifiant(): void
    {
        [$driver, $contract] = $this->driverOnContract('Agent Test A', 'T-0001');
        $this->contractPayment($driver, $contract, '2026-12-14', 'pending', 6500);

        $this->getAs($this->adminToken(['view-dashboard', 'view-payments']), self::PATH.'/contract_payments')->assertOk()
            ->assertJsonPath('lines.0.id', null)->assertJsonPath('lines.0.name', 'Agent Test A');
    }

    #[DataProvider('montants')]
    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(string $measure): void
    {
        $token = $this->adminToken(self::ALL);
        $this->seedDrivers(2, 'A');
        $before = $this->countQueries($token, self::PATH.'/'.$measure);
        $this->seedDrivers(10, 'B');

        $this->assertSame($before, $this->countQueries($token, self::PATH.'/'.$measure));
    }

    /** @return array<string, array{string}> */
    public static function montants(): array
    {
        return ['paiements' => ['contract_payments'], 'commissions' => ['commissions'], 'courses' => ['rides'], 'versements' => ['disbursements']];
    }

    private function seedDrivers(int $count, string $prefix): void
    {
        foreach (range(1, $count) as $n) {
            [$driver, $contract] = $this->driverOnContract("Agent {$prefix}{$n}", "{$prefix}-{$n}");
            $this->contractPayment($driver, $contract, '2026-12-14', 'pending', 6500);
            $this->commission($driver, 750, '2026-12-10 09:00:00');
            $this->statement($contract, '2026-10-01', 40_000);
        }
    }

    /** @return array{Driver, VehicleContract} */
    private function driverOnContract(string $name, string $number, ?string $ownerId = null): array
    {
        $ownerId ??= User::factory()->profil(Profil::Owner)->create(['name' => "Propriétaire de {$number}"])->id;
        $vehicle = Vehicle::factory()->create(['vehicle_number' => $number, 'owner_id' => $ownerId]);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['start_date' => '2026-05-04']);
        $driver = Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
        DriverContract::factory()->forVehicleContract($contract)->create(['driver_id' => $driver->id, 'start_date' => '2026-05-04']);

        return [$driver, $contract];
    }

    private function contractPayment(Driver $driver, VehicleContract $contract, string $day, string $status, int $amount): void
    {
        Payment::factory()->onDay($day)->status($status)->create(['driver_id' => $driver->id, 'vehicle_contract_id' => $contract->id, 'amount' => $amount]);
    }

    private function payment(Driver $driver, string $type, string $day, string $status, int $amount): void
    {
        Payment::factory()->onDay($day)->status($status)->create(['driver_id' => $driver->id, 'vehicle_contract_id' => null, 'payment_type' => $type, 'amount' => $amount]);
    }

    private function commission(Driver $driver, int $amount, string $completedAt, string $status = 'active'): void
    {
        $booking = Booking::factory()->completed($driver)->create(['completed_at' => $completedAt]);
        Commission::create(['driver_id' => $driver->id, 'booking_id' => $booking->id, 'amount' => $amount, 'date' => substr($completedAt, 0, 10), 'status' => $status]);
    }

    private function statement(VehicleContract $contract, string $month, int $net): void
    {
        RemunerationStatement::factory()->validated()->create(['vehicle_contract_id' => $contract->id, 'month' => $month, 'balance_due' => $net]);
    }

    private function disbursement(VehicleContract $contract, int $amount, string $status = 'recorded'): void
    {
        OwnerDisbursement::create(['vehicle_contract_id' => $contract->id, 'paid_on' => '2026-12-05', 'amount' => $amount, 'method' => 'mobile_money', 'status' => $status]);
    }

    private function detail(string $measure, string $query = ''): TestResponse
    {
        return $this->getAs($this->adminToken(self::ALL), self::PATH.'/'.$measure.$query)->assertOk();
    }
}
