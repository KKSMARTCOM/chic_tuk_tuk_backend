<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Actions\BuildStatementFigures;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Les gains du propriétaire sur une période, tous véhicules : le tableau de bord. */
class OwnerEarningsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');
        config(['remuneration.first_month' => '2026-09', 'remuneration.owner_visible' => true]);
        $this->owner = User::factory()->profil(Profil::Owner)->create(['password' => Hash::make('bon-mot-de-passe')]);
        Permission::findOrCreate('view-own-payments', 'web');
        $this->owner->givePermissionTo('view-own-payments');
        $this->token = $this->postJson('/api/v1/auth/login', ['email' => $this->owner->email, 'password' => 'bon-mot-de-passe'])->json('token');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function earnings(string $query)
    {
        return $this->withHeader('Authorization', "Bearer {$this->token}")->getJson("/api/v1/owner/earnings?{$query}");
    }

    private function contract(string $number, string $start = '2026-01-05', ?User $owner = null, string $status = 'active', ?Vehicle $vehicle = null): VehicleContract
    {
        $owner ??= $this->owner;
        $vehicle ??= Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => $number]);

        return VehicleContract::factory()->forVehicle($vehicle)->create(['owner_id' => $owner->id, 'start_date' => $start, 'status' => $status]);
    }

    private function pay(VehicleContract $contract, string $day, float $net = 4000, string $status = 'completed', string $type = 'contract'): Payment
    {
        return Payment::factory()->for($contract, 'vehicleContract')->onDay($day)->status($status)
            ->create(['net_amount' => $net, 'amount' => $net, 'payment_type' => $type]);
    }

    public function test_l_encaisse_compte_les_paiements_payes_de_mes_contrats_par_vehicule(): void
    {
        $second = $this->contract('T-0002', '2026-02-02');
        $first = $this->contract('T-0001');
        $this->pay($first, '2026-12-01');
        $this->pay($first, '2026-12-02');
        $this->pay($second, '2026-12-01');
        $this->pay($first, '2026-12-03', 4000, 'pending');
        $this->pay($first, '2026-12-04', 4000, 'cancelled');
        $this->pay($first, '2026-12-04', 2500, 'completed', 'subscription_revenue');
        $this->pay($first, '2026-11-30');
        $this->pay($this->contract('T-0009', '2026-01-05', User::factory()->profil(Profil::Owner)->create()), '2026-12-01');

        $this->earnings('from=2026-12-01&to=2026-12-08')
            ->assertOk()
            ->assertJsonPath('vehicles.*.vehicle_number', ['T-0001', 'T-0002'])
            ->assertJsonPath('vehicles.0.collected', 8000)
            ->assertJsonPath('vehicles.1.collected', 4000)
            // Le mois d'avant la période ouvre la courbe, sans compter dans les cumuls.
            ->assertJsonCount(2, 'months')
            ->assertJsonPath('months.0.month', '2026-11')
            ->assertJsonPath('months.0.lead', true)
            ->assertJsonPath('months.0.collected', [4000, 0])
            ->assertJsonPath('months.1.month', '2026-12')
            ->assertJsonPath('months.1.lead', false)
            ->assertJsonPath('months.1.collected', [8000, 4000])
            ->assertJsonPath('totals.collected', 12000)
            ->assertJsonPath('totals.pending_count', 1)
            ->assertJsonPath('totals.pending_amount', 4000)
            ->assertJsonPath('first_start', '2026-01-05');
    }

    public function test_le_contrat_de_l_ancien_proprietaire_ne_compte_pas(): void
    {
        $previousOwner = User::factory()->profil(Profil::Owner)->create();
        $vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id, 'vehicle_number' => 'T-0001']);
        $old = $this->contract('T-0001', '2026-01-05', $previousOwner, 'completed', $vehicle);
        $old->update(['end_date' => '2026-12-31']);
        $this->pay($old, '2026-10-06');
        RemunerationStatement::factory()->for($old, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 50_000, 'figures' => ['revenue' => 59_000, 'recovered' => 0, 'deducted_total' => 9_000, 'balance_due' => 50_000],
        ]);
        OwnerDisbursement::create(['vehicle_contract_id' => $old->id, 'paid_on' => '2026-11-05', 'amount' => 50_000, 'method' => 'mobile_money', 'status' => 'recorded']);
        $this->contract('T-0001', '2026-11-02', vehicle: $vehicle);

        $this->earnings('from=2026-10-01&to=2026-12-08')
            ->assertOk()
            ->assertJsonPath('totals.collected', 0)
            ->assertJsonPath('totals.net_validated', 0)
            ->assertJsonPath('totals.disbursed', 0)
            ->assertJsonPath('totals.outstanding', 0)
            ->assertJsonPath('vehicles.0.net_validated', 0);
    }

    public function test_pas_de_periode_precedente_avant_le_premier_contrat(): void
    {
        $recent = $this->contract('T-0001', '2026-11-25');
        $this->pay($recent, '2026-12-01');
        $this->earnings('from=2026-12-01&to=2026-12-08')->assertJsonPath('totals.collected_previous', null);

        $older = $this->contract('T-0002', '2026-10-01');
        $this->pay($older, '2026-11-24', 3000);
        $this->earnings('from=2026-12-01&to=2026-12-08')->assertJsonPath('totals.collected_previous', 3000);
    }

    public function test_le_net_vient_des_fiches_et_novembre_est_en_relecture(): void
    {
        $contract = $this->contract('T-0001', '2026-09-01');
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 31_210,
            'figures' => ['revenue' => 40_210, 'recovered' => 0, 'deducted_total' => 9_000, 'balance_due' => 31_210],
        ]);

        $response = $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('vehicles.0.net_validated', 31210)
            ->assertJsonPath('totals.net_validated', 31210)
            ->assertJsonPath('totals.charges_deducted', 9000);

        $this->assertGreaterThan(0, $response->json('activity.counted_days'));
    }

    public function test_le_verse_se_lit_a_la_date_du_versement(): void
    {
        $contract = $this->contract('T-0001', '2026-09-01');
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2026-09-01', 'balance_due' => 100_000, 'figures' => ['revenue' => 109_000, 'recovered' => 0, 'deducted_total' => 9_000, 'balance_due' => 100_000],
        ]);
        OwnerDisbursement::create(['vehicle_contract_id' => $contract->id, 'paid_on' => '2026-10-06', 'amount' => 80_000, 'method' => 'mobile_money', 'status' => 'recorded']);
        OwnerDisbursement::create(['vehicle_contract_id' => $contract->id, 'paid_on' => '2026-10-07', 'amount' => 30_000, 'method' => 'mobile_money', 'status' => 'cancelled']);

        $this->earnings('from=2026-10-01&to=2026-10-31')->assertOk()
            ->assertJsonPath('totals.disbursed', 80000)
            ->assertJsonPath('vehicles.0.disbursed', 80000)
            ->assertJsonPath('totals.outstanding', 20000)
            ->assertJsonPath('months.0.month', '2026-09')
            ->assertJsonPath('months.0.disbursed', [0])
            ->assertJsonPath('months.1.disbursed', [80000]);
    }

    public function test_les_montants_sont_rendus_mois_par_mois_sans_mois_d_avant_au_debut(): void
    {
        $contract = $this->contract('T-0001');
        $this->pay($contract, '2026-03-10', 50_000);
        $this->pay($contract, '2026-03-20', 10_000);

        $response = $this->earnings('from=2026-01-05&to=2026-12-08')->assertOk()
            ->assertJsonCount(12, 'months')
            ->assertJsonPath('months.0.month', '2026-01')
            ->assertJsonPath('months.0.lead', false)
            ->assertJsonPath('months.2.month', '2026-03')
            ->assertJsonPath('months.2.collected', [60000])
            // Avant les fiches : pas de net.
            ->assertJsonPath('months.2.net', [null])
            ->assertJsonPath('months.3.collected', [0]);

        $this->assertArrayNotHasKey('collected', $response->json());
        $this->assertArrayNotHasKey('granularity', $response->json());
    }

    public function test_chaque_vehicule_a_ses_cumuls_de_la_periode(): void
    {
        $first = $this->contract('T-0001', '2026-09-01');
        $second = $this->contract('T-0002', '2026-09-01');
        RemunerationStatement::factory()->for($first, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 31_210,
            'figures' => ['revenue' => 40_210, 'recovered' => 0, 'deducted_total' => 9_000, 'balance_due' => 31_210],
        ]);
        $this->pay($first, '2026-12-01');
        $this->pay($first, '2026-12-02');
        $this->pay($second, '2026-12-01');
        OwnerDisbursement::create(['vehicle_contract_id' => $first->id, 'paid_on' => '2026-10-06', 'amount' => 20_000, 'method' => 'mobile_money', 'status' => 'recorded']);

        $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('vehicles.0.collected', 8000)
            ->assertJsonPath('vehicles.0.net_validated', 31210)
            ->assertJsonPath('vehicles.0.disbursed', 20000)
            ->assertJsonPath('vehicles.0.outstanding', 11210)
            ->assertJsonPath('vehicles.1.collected', 4000)
            ->assertJsonPath('vehicles.1.net_validated', 0)
            ->assertJsonPath('vehicles.1.disbursed', 0)
            ->assertJsonPath('vehicles.1.outstanding', 0);
    }

    public function test_le_reste_a_verser_d_un_vehicule_ne_descend_pas_sous_zero(): void
    {
        $contract = $this->contract('T-0001', '2026-09-01');
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 10_000,
            'figures' => ['revenue' => 10_000, 'recovered' => 0, 'deducted_total' => 0, 'balance_due' => 10_000],
        ]);
        OwnerDisbursement::create(['vehicle_contract_id' => $contract->id, 'paid_on' => '2026-11-06', 'amount' => 15_000, 'method' => 'mobile_money', 'status' => 'recorded']);

        $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('vehicles.0.outstanding', 0);
    }

    public function test_le_reste_a_verser_du_cadre_est_la_somme_de_celui_des_vehicules(): void
    {
        $over = $this->contract('T-0001', '2026-09-01');
        $due = $this->contract('T-0002', '2026-09-01');
        foreach ([[$over, 10_000], [$due, 20_000]] as [$contract, $net]) {
            RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
                'month' => '2026-10-01', 'balance_due' => $net,
                'figures' => ['revenue' => $net, 'recovered' => 0, 'deducted_total' => 0, 'balance_due' => $net],
            ]);
        }
        OwnerDisbursement::create(['vehicle_contract_id' => $over->id, 'paid_on' => '2026-11-06', 'amount' => 15_000, 'method' => 'mobile_money', 'status' => 'recorded']);

        $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('vehicles.0.outstanding', 0)
            ->assertJsonPath('vehicles.1.outstanding', 20000)
            ->assertJsonPath('totals.outstanding', 20000);
    }

    public function test_un_vehicule_a_deux_contrats_additionne_les_deux(): void
    {
        $vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id, 'vehicle_number' => 'T-0001']);
        $old = $this->contract('T-0001', '2026-01-05', status: 'completed', vehicle: $vehicle);
        $new = $this->contract('T-0001', '2026-10-01', vehicle: $vehicle);
        RemunerationStatement::factory()->for($old, 'contract')->validated()->create([
            'month' => '2026-09-01', 'balance_due' => 5_000,
            'figures' => ['revenue' => 5_000, 'recovered' => 0, 'deducted_total' => 0, 'balance_due' => 5_000],
        ]);
        RemunerationStatement::factory()->for($new, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 7_000,
            'figures' => ['revenue' => 7_000, 'recovered' => 0, 'deducted_total' => 0, 'balance_due' => 7_000],
        ]);

        $this->earnings('from=2026-09-01&to=2026-12-08')->assertOk()
            ->assertJsonCount(1, 'vehicles')
            ->assertJsonPath('vehicles.0.net_validated', 12000)
            ->assertJsonPath('vehicles.0.outstanding', 12000);
    }

    public function test_le_net_estime_compte_le_mois_en_cours_et_le_mois_en_relecture(): void
    {
        $contract = $this->contract('T-0001', '2026-09-01');
        RemunerationStatement::factory()->for($contract, 'contract')->validated()->create([
            'month' => '2026-10-01', 'balance_due' => 31_210,
            'figures' => ['revenue' => 40_210, 'recovered' => 0, 'deducted_total' => 9_000, 'balance_due' => 31_210],
        ]);
        for ($day = Carbon::parse('2026-11-02'); $day->lte('2026-12-07'); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $this->pay($contract, $day->toDateString(), 6_000);
            }
        }
        $figures = app(BuildStatementFigures::class);
        $november = $figures($contract, '2026-11', ownerEstimate: true)->balanceDue;
        $december = $figures($contract->fresh(), '2026-12', ownerEstimate: true)->balanceDue;
        $this->assertGreaterThan(0, $november);
        $this->assertGreaterThan(0, $december);
        $estimate = fn ($value) => abs((float) $value - ($november + $december)) < 0.01;

        $near = fn (float $expected) => fn ($value) => abs((float) $value - $expected) < 0.01;

        $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('totals.net_validated', 31210)
            ->assertJsonPath('totals.net_estimate', $estimate)
            ->assertJsonPath('vehicles.0.net_estimate', $estimate)
            ->assertJsonPath('months.0.month', '2026-09')
            ->assertJsonPath('months.0.lead', true)
            ->assertJsonPath('months.1.net', [31210])
            ->assertJsonPath('months.1.net_estimate', false)
            ->assertJsonPath('months.2.net.0', $near($november))
            ->assertJsonPath('months.2.net_estimate', true)
            ->assertJsonPath('months.3.net.0', $near($december))
            ->assertJsonPath('months.3.net_estimate', true);

        // Un mois tout entier validé n'a rien d'estimé.
        $this->earnings('from=2026-10-01&to=2026-10-31')->assertOk()
            ->assertJsonPath('totals.net_estimate', 0);
    }

    public function test_fiches_fermees_ni_net_ni_verse(): void
    {
        config(['remuneration.owner_visible' => false]);
        $this->pay($this->contract('T-0001'), '2026-12-01');

        $this->earnings('from=2026-12-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('statements_visible', false)
            ->assertJsonPath('totals.net_estimate', null)
            ->assertJsonPath('vehicles.0.net_estimate', null)
            ->assertJsonPath('totals.net_validated', null)
            ->assertJsonPath('totals.charges_deducted', null)
            ->assertJsonPath('totals.disbursed', null)
            ->assertJsonPath('totals.outstanding', null)
            ->assertJsonPath('totals.collected', 4000)
            ->assertJsonPath('vehicles.0.collected', 4000)
            ->assertJsonPath('vehicles.0.net_validated', null)
            ->assertJsonPath('vehicles.0.disbursed', null)
            ->assertJsonPath('vehicles.0.outstanding', null)
            ->assertJsonPath('months.1.collected', [4000])
            ->assertJsonPath('months.1.net', null)
            ->assertJsonPath('months.1.disbursed', null);
    }

    public function test_sans_vehicule_en_service_la_reponse_est_vide_et_valide(): void
    {
        $vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id, 'vehicle_number' => 'T-0001']);
        VehicleContract::factory()->forVehicle($vehicle)->create(['owner_id' => $this->owner->id, 'start_date' => null, 'status' => 'pending']);

        $this->earnings('from=2026-10-01&to=2026-12-08')->assertOk()
            ->assertJsonPath('vehicles', [])
            ->assertJsonPath('first_start', null)
            ->assertJsonPath('totals.collected', 0)
            ->assertJsonPath('totals.collected_previous', null);
    }

    public static function invalidRanges(): array
    {
        return [
            'sans premier jour' => ['to=2026-12-08', 'from', 'Choisissez le premier jour.'],
            'à l\'envers' => ['from=2026-12-08&to=2026-12-01', 'to', 'Le dernier jour doit suivre le premier.'],
            'dans le futur' => ['from=2026-12-01&to=2026-12-09', 'to', 'La période ne peut pas finir après aujourd\'hui.'],
            'plus de trois ans' => ['from=2023-01-01&to=2026-12-08', 'from', 'Choisissez une période de trois ans au plus.'],
            'mal écrite' => ['from=01/12/2026&to=2026-12-08', 'from', 'Choisissez le premier jour.'],
        ];
    }

    #[DataProvider('invalidRanges')]
    public function test_une_periode_invalide_repond_422(string $query, string $field, string $message): void
    {
        $this->earnings($query)->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath("errors.{$field}.0", $message);
    }

    public function test_un_jeton_admin_est_refuse(): void
    {
        $admin = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        $admin->givePermissionTo('view-own-payments');
        Auth::forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'bon-mot-de-passe'])->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/owner/earnings?from=2026-12-01&to=2026-12-08')
            ->assertForbidden();
    }
}
