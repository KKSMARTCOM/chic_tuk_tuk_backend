<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** GET /api/v1/admin/payments : les nombres par statut, le total filtré et les totaux des jours. */
class AdminPaymentsListTotalsTest extends TestCase
{
    use RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/payments';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->token = $this->adminToken(['view-payments']);
    }

    public function test_chaque_nombre_est_celui_des_lignes_de_son_statut(): void
    {
        $this->some(3, 'pending');
        $this->some(2, 'completed');
        $this->some(4, 'cancelled');

        $counts = $this->page()['counts'];

        $this->assertSame(['all' => 5, 'pending' => 3, 'completed' => 2, 'cancelled' => 4], $counts);
        foreach (['pending', 'completed', 'cancelled'] as $status) {
            $page = $this->page("filter[status]={$status}");
            $this->assertCount($counts[$status], $page['payments'], $status);
            $this->assertSame($counts, $page['counts'], $status);
        }
    }

    public function test_tous_ecarte_les_annules_des_lignes_du_total_et_des_jours(): void
    {
        $this->some(1, 'completed', ['amount' => 1000, 'payment_date' => '2027-01-02']);
        $this->some(1, 'cancelled', ['amount' => 9000, 'payment_date' => '2027-01-02']);

        $page = $this->page();

        $this->assertSame(['completed'], array_column($page['payments'], 'status'));
        $this->assertEquals(['count' => 1, 'amount' => 1000], $page['total']);
        $this->assertEquals([['date' => '2027-01-02', 'count' => 1, 'amount' => 1000, 'unassigned' => null, 'pending' => 0]], $page['days']);
    }

    public function test_le_total_est_celui_de_toutes_les_pages(): void
    {
        $this->some(30, 'pending', ['amount' => 1500.5]);

        $page = $this->page('filter[status]=pending&page=2');

        $this->assertCount(5, $page['payments']);
        $this->assertEquals(['count' => 30, 'amount' => 45015], $page['total']);
    }

    public function test_un_jour_coupe_garde_son_total_entier(): void
    {
        $this->some(20, 'pending', ['amount' => 100, 'payment_date' => '2027-01-02']);
        $this->some(10, 'completed', ['amount' => 200, 'payment_date' => '2027-01-02']);
        $this->some(1, 'completed', ['amount' => 50, 'payment_date' => '2027-01-01']);
        $day = ['date' => '2027-01-02', 'count' => 30, 'amount' => 4000, 'unassigned' => null, 'pending' => 20];

        $this->assertEquals([$day], $this->page()['days']);
        $this->assertEquals([$day, ['date' => '2027-01-01', 'count' => 1, 'amount' => 50, 'unassigned' => null, 'pending' => 0]], $this->page('page=2')['days']);
        $this->assertSame([], $this->page('sort=-amount')['days']);
    }

    public function test_les_nombres_et_le_total_suivent_les_filtres(): void
    {
        $driver = Driver::factory()->create();
        $this->some(2, 'pending', ['driver_id' => $driver->id, 'amount' => 100]);
        $this->some(3, 'pending');

        $page = $this->page("filter[driver_id]={$driver->id}");

        $this->assertSame(['all' => 2, 'pending' => 2, 'completed' => 0, 'cancelled' => 0], $page['counts']);
        $this->assertEquals(['count' => 2, 'amount' => 200], $page['total']);
    }

    public function test_la_recherche_trouve_un_vehicule(): void
    {
        $vehicle = Vehicle::factory()->create(['vehicle_number' => '2FJ8194RB']);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create();
        [$found] = $this->some(1, 'pending', ['vehicle_contract_id' => $contract->id]);
        $this->some(1, 'pending');

        $this->assertSame([$found->id], array_column($this->page('filter[search]=2fj81')['payments'], 'id'));
    }

    public function test_la_recherche_trouve_un_agent_le_vehicule_de_son_contrat_et_une_reference(): void
    {
        $driver = Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => 'Koffi Agossou'])->id]);
        $contract = DriverContract::factory()->create(['vehicle_id' => Vehicle::factory()->create(['vehicle_number' => '2GC4662RB'])->id]);
        $named = $this->some(2, 'pending', ['driver_id' => $driver->id]);
        [$driven] = $this->some(1, 'completed', ['driver_contract_id' => $contract->id]);
        [$referenced] = $this->some(1, 'pending', ['reference_number' => 'MM-48521']);
        $ids = fn (string $query) => collect($this->page($query)['payments'])->pluck('id')->sort()->values()->all();

        $this->assertSame(collect($named)->pluck('id')->sort()->values()->all(), $ids('filter[search]=agossou'));
        $this->assertSame([$driven->id], $ids('filter[search]=2gc4662'));
        $this->assertSame([$referenced->id], $ids('filter[search]=mm-485'));
        $this->assertSame([], $ids('filter[search]=2gc4662&filter[status]=pending'));
        $this->assertSame([], $ids('filter[search]=personne'));
    }

    public function test_les_jours_d_arret_ne_se_calculent_qu_une_fois(): void
    {
        VehicleContract::factory()->create();

        $this->assertCount(1, $this->queriesOf('compact=1&filter[anomaly]=stopped_day')
            ->filter(fn (string $sql) => str_contains($sql, 'from "vehicle_contracts"') && str_contains($sql, '"status" !=')));
    }

    public function test_un_meme_jour_met_le_dernier_enregistre_en_haut(): void
    {
        $old = $this->some(1, 'pending', ['payment_date' => '2027-01-02', 'created_at' => '2027-01-02 08:00:00'])[0];
        $new = $this->some(1, 'pending', ['payment_date' => '2027-01-02', 'created_at' => '2027-01-02 09:00:00'])[0];

        $this->assertSame([$new->id, $old->id], array_column($this->page()['payments'], 'id'));
        $this->assertSame([$old->id, $new->id], array_column($this->page('sort=payment_date')['payments'], 'id'));
    }

    public function test_les_agents_se_trient_par_nom(): void
    {
        foreach (['Bio', 'Awa', 'Codjo'] as $name) {
            $driver = Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
            $this->some(1, 'pending', ['driver_id' => $driver->id]);
        }
        $names = fn (string $sort) => array_map(fn (array $row) => $row['driver']['name'], $this->page("sort={$sort}")['payments']);

        $this->assertSame(['Awa', 'Bio', 'Codjo'], $names('driver_name'));
        $this->assertSame(['Codjo', 'Bio', 'Awa'], $names('-driver_name'));
    }

    // ----- Permissions et refus -------------------------------------------------

    public function test_le_filtre_proprietaire_demande_sa_permission(): void
    {
        $owner = User::factory()->profil(Profil::Owner)->create();

        $this->getAs($this->token, self::PATH."?filter[owner_id]={$owner->id}")->assertForbidden();
        $this->getAs($this->adminToken(['view-payments', 'view-owners']), self::PATH."?filter[owner_id]={$owner->id}")->assertOk();
    }

    /** @return array<string, array{0: string}> */
    public static function refused(): array
    {
        return [
            'date' => ['filter[date_from]=hier'], 'an zéro' => ['filter[date_from]=0000-01-01'],
            'agent' => ['filter[driver_id]=nope'], 'propriétaire' => ['filter[owner_id]=nope'], 'deux propriétaires' => ['filter[owner_id]=a,b'],
            'deux anomalies' => ['filter[anomaly]=a,b'], 'tri' => ['sort=nope'],
        ];
    }

    #[DataProvider('refused')]
    public function test_une_valeur_inconnue_est_refusee(string $query): void
    {
        $this->getAs($this->adminToken(['view-payments', 'view-owners']), self::PATH.'?'.$query)->assertStatus(400)->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    // ----- L'ancien écran, et le poids ------------------------------------------

    public function test_sans_compact_la_reponse_garde_ses_agents_et_ses_cartes(): void
    {
        $this->some(2, 'pending', ['amount' => 500]);

        $page = $this->page();

        $this->assertCount(2, $page['drivers']);
        $this->assertEquals(1000, $page['stats']['pending_payments_amount']);
        $this->assertSame([1, 1, 25, 2], array_values($page['pagination']));
    }

    public function test_compact_retire_les_menus_et_leurs_requetes(): void
    {
        $this->some(2, 'pending');

        $page = $this->page('compact=1');

        $this->assertSame([[], null], [$page['drivers'], $page['stats']]);
        DB::enableQueryLog();
        $this->page('compact=1');
        $this->assertStringNotContainsString('"commissions"', implode("\n", array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $add = function (int $count): void {
            foreach (range(1, $count) as $i) {
                // Un contrat soldé demande à chaque paiement s'il revient au propriétaire ou à l'agence.
                $vehicle = Vehicle::factory()->create();
                $contract = VehicleContract::factory()->forVehicle($vehicle)->create($i % 2 ? ['status' => 'completed', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'] : []);
                $agent = DriverContract::factory()->forVehicleContract($contract)->create();
                $this->some(1, 'completed', ['driver_id' => $agent->driver_id, 'driver_contract_id' => $agent->id, 'vehicle_contract_id' => $contract->id, 'payment_date' => '2026-12-15']);
            }
        };
        $path = self::PATH.'?compact=1&per_page=100';
        $add(4);
        $before = $this->countQueries($this->token, $path);
        $add(20);

        $this->assertSame($before, $this->countQueries($this->token, $path));
        $this->assertLessThanOrEqual(15, $before);
    }

    /** @return list<Payment> */
    private function some(int $count, string $status, array $attributes = []): array
    {
        return Payment::factory()->count($count)->status($status)->create($attributes)->all();
    }

    /** @return Collection<int, string> les requêtes SQL d'une lecture */
    private function queriesOf(string $query): Collection
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->page($query);
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->pluck('query');
    }

    private function page(string $query = ''): array
    {
        return $this->getAs($this->token, self::PATH.($query ? "?{$query}" : ''))->assertOk()->json();
    }
}
