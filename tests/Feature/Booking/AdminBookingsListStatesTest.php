<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\ListBookingTodos;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/**
 * GET /api/v1/admin/bookings : les états, leurs nombres et les totaux des jours. Horloge au samedi
 * 2 janvier 2027, 10 h UTC (11 h au Bénin).
 */
class AdminBookingsListStatesTest extends TestCase
{
    use RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/bookings';

    private const STATES = ['upcoming', 'unassigned', 'awaiting_client', 'completed', 'not_done'];

    private string $token;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-02 10:00:00');
        $this->token = $this->adminToken(['view-bookings', 'edit-bookings']);
        $this->driver = Driver::factory()->create();
    }

    // ----- États et nombres ----------------------------------------------------

    public function test_chaque_nombre_est_celui_des_lignes_de_son_etat(): void
    {
        $this->oneOfEach();

        $counts = $this->page()['counts'];

        $this->assertSame(['all' => 9, 'upcoming' => 4, 'unassigned' => 2, 'awaiting_client' => 1, 'completed' => 1, 'not_done' => 3], $counts);
        foreach (self::STATES as $state) {
            $page = $this->page("filter[state]={$state}");
            $this->assertCount($counts[$state], $page['data'], $state);
            $this->assertSame($counts[$state], $page['total'], $state);
            $this->assertSame($counts, $page['counts'], "Les nombres ne suivent pas l'état ({$state}).");
        }
    }

    public function test_les_nombres_suivent_la_recherche_et_les_filtres(): void
    {
        $this->oneOfEach();
        Booking::factory()->confirmed($this->driver)->create(['client_name' => 'Awa Dossou', 'pickup_date' => '2027-01-03']);

        $this->assertSame(['all' => 1, 'upcoming' => 1, 'unassigned' => 0, 'awaiting_client' => 0, 'completed' => 0, 'not_done' => 0], $this->page('filter[search]=dossou&filter[state]=completed')['counts']);
        $this->assertSame(4, $this->page('filter[driver_id]='.$this->driver->id)['counts']['all']);
    }

    public function test_a_venir_garde_un_depart_deja_passe_et_met_le_plus_proche_en_haut(): void
    {
        $late = $this->booking(['pickup_date' => '2027-01-01', 'pickup_time' => '18:00']);
        $far = $this->booking(['pickup_date' => '2027-02-01']);
        $soon = $this->booking(['pickup_date' => '2027-01-02', 'pickup_time' => '15:00']);
        $this->booking(['status' => 'awaiting_client']);

        $this->assertSame([$late->id, $soon->id, $far->id], array_column($this->page('filter[state]=upcoming')['data'], 'id'));
    }

    public function test_les_courses_finies_montrent_la_plus_recente_en_haut(): void
    {
        $old = $this->booking(['status' => 'cancelled', 'pickup_date' => '2026-12-01']);
        $new = $this->booking(['status' => 'expired', 'pickup_date' => '2026-12-20']);

        $this->assertSame([$new->id, $old->id], array_column($this->page('filter[state]=not_done')['data'], 'id'));
    }

    public function test_sans_agent_et_en_attente_du_client_suivent_les_dossiers_a_traiter(): void
    {
        $parent = $this->booking(['is_recurring' => true, 'days' => 5]);
        // La journée d'un abonnement revient à son titulaire : elle n'attend pas une affectation.
        $this->booking(['parent_booking_id' => $parent->id]);
        $quote = $this->booking(['status' => 'awaiting_client', 'round_trip' => true]);
        // Le retour attend avec son aller.
        $this->booking(['status' => 'awaiting_client', 'parent_booking_id' => $quote->id, 'trip_type' => 'return']);
        $this->booking();

        $viewer = User::factory()->profil(Profil::Admin)->create();
        $viewer->givePermissionTo(['view-bookings', 'edit-bookings']);
        $todos = collect(app(ListBookingTodos::class)($viewer))->groupBy('type')->map(fn ($rows) => $rows->pluck('targetId')->sort()->values()->all());

        foreach (['unassigned' => 'booking_unassigned', 'awaiting_client' => 'quote_awaiting'] as $state => $type) {
            $this->assertSame($todos[$type], collect($this->page("filter[state]={$state}")['data'])->pluck('id')->sort()->values()->all(), $state);
        }
    }

    // ----- Totaux des jours ----------------------------------------------------

    public function test_les_totaux_d_un_jour_couvrent_les_lignes_des_autres_pages(): void
    {
        Booking::factory()->count(28)->confirmed($this->driver)->create(['pickup_date' => '2027-01-05']);
        Booking::factory()->count(2)->create(['pickup_date' => '2027-01-05']);

        foreach ([1, 2] as $page) {
            $this->assertSame([['date' => '2027-01-05', 'count' => 30, 'amount' => null, 'unassigned' => 2, 'pending' => null]], $this->page("filter[state]=upcoming&page={$page}")['days']);
        }
        // Les totaux suivent l'état affiché.
        $this->assertSame(2, $this->page('filter[state]=unassigned')['days'][0]['count']);
    }

    public function test_seuls_les_jours_de_la_page_sont_rendus_et_seulement_avec_le_tri_par_depart(): void
    {
        $this->booking(['pickup_date' => '2027-01-05']);
        $this->booking(['pickup_date' => '2027-01-06']);

        $this->assertSame(['2027-01-05'], array_column($this->page('filter[state]=upcoming&per_page=1')['days'], 'date'));
        $this->assertSame(['2027-01-06', '2027-01-05'], array_column($this->page('sort=-pickup_at')['days'], 'date'));
        $this->assertSame([], $this->page('filter[state]=upcoming&sort=base_price')['days']);
        $this->assertSame([], $this->page()['days']);
    }

    // ----- Filtres -------------------------------------------------------------

    public function test_la_recherche_trouve_le_client_son_compte_un_lieu_ou_un_numero(): void
    {
        $typed = $this->booking(['client_name' => 'Awa Dossou', 'user_id' => null]);
        $account = $this->booking(['client_name' => null, 'user_id' => User::factory()->create(['name' => 'Awa Zinsou'])->id]);
        $place = $this->booking(['to_location' => 'Marché Dantokpa, Cotonou']);
        $phone = $this->booking(['phone' => '+2290190112233']);

        $found = fn (string $search) => collect($this->page('filter[search]='.urlencode($search))['data'])->pluck('id')->sort()->values()->all();

        $this->assertSame(collect([$typed->id, $account->id])->sort()->values()->all(), $found('awa'));
        $this->assertSame([$place->id], $found('dantokpa, cotonou'));
        $this->assertSame([$phone->id], $found('90112233'));
        $this->assertSame([$typed->id], $found(strtolower($typed->booking_number)));
    }

    public function test_les_dates_bornent_le_jour_du_depart(): void
    {
        foreach (['2027-01-04', '2027-01-05', '2027-01-06'] as $day) {
            $this->booking(['pickup_date' => $day]);
        }

        $page = $this->page('filter[state]=upcoming&filter[date_from]=2027-01-05&filter[date_to]=2027-01-05');

        $this->assertSame(['2027-01-05'], array_column($page['days'], 'date'));
        $this->assertSame(1, $page['counts']['all']);
    }

    public function test_le_statut_exact_se_combine_a_l_etat(): void
    {
        $this->oneOfEach();

        $this->assertSame(['confirmed'], array_unique(array_column($this->page('filter[state]=upcoming&filter[status]=confirmed')['data'], 'status')));
        $this->assertSame([], $this->page('filter[state]=completed&filter[status]=confirmed')['data']);
    }

    /** @return array<string, array{0: string}> */
    public static function refused(): array
    {
        return ['état' => ['filter[state]=nope'], 'date' => ['filter[date_from]=hier'], 'jour impossible' => ['filter[date_to]=2027-02-31'], 'agent' => ['filter[driver_id]=nope']];
    }

    #[DataProvider('refused')]
    public function test_une_valeur_inconnue_est_refusee(string $query): void
    {
        $this->getAs($this->token, self::PATH.'?'.$query)->assertStatus(400)->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    // ----- Les journées d'un abonnement -----------------------------------------

    public function test_le_jour_17_sur_20_et_son_retour(): void
    {
        $parent = $this->booking(['is_recurring' => true, 'round_trip' => true, 'days' => 20, 'pickup_date' => '2026-12-01', 'status' => 'completed']);
        $this->booking(['parent_booking_id' => $parent->id, 'trip_type' => 'return', 'pickup_date' => '2026-12-01', 'status' => 'completed']);
        foreach (range(2, 17) as $day) {
            foreach (['go', 'return'] as $leg) {
                $last[$leg] = $this->booking(['parent_booking_id' => $parent->id, 'trip_type' => $leg, 'pickup_date' => sprintf('2026-12-%02d', $day), 'status' => 'completed']);
            }
        }

        $rows = collect($this->page('sort=-pickup_at&per_page=100')['data'])->keyBy('id');

        $this->assertSame([17, 20, false], [$rows[$last['go']->id]['subscription_day'], $rows[$last['go']->id]['subscription_total'], $rows[$last['go']->id]['is_return']]);
        $this->assertSame([17, 20, true], [$rows[$last['return']->id]['subscription_day'], $rows[$last['return']->id]['subscription_total'], $rows[$last['return']->id]['is_return']]);
        $this->assertSame([1, 20], [$rows[$parent->id]['subscription_day'], $rows[$parent->id]['subscription_total']]);
    }

    public function test_une_journee_rattrapee_ne_depasse_pas_le_total(): void
    {
        $parent = $this->booking(['is_recurring' => true, 'days' => 3, 'pickup_date' => '2026-12-01', 'status' => 'completed']);
        $missed = $this->booking(['parent_booking_id' => $parent->id, 'pickup_date' => '2026-12-02', 'status' => 'missed']);
        $next = $this->booking(['parent_booking_id' => $parent->id, 'pickup_date' => '2026-12-03', 'status' => 'completed']);
        $makeup = $this->booking(['parent_booking_id' => $parent->id, 'pickup_date' => '2026-12-04', 'status' => 'completed']);

        $rows = collect($this->page('sort=pickup_at')['data'])->keyBy('id');

        $this->assertSame([2, 2, 3], [$rows[$missed->id]['subscription_day'], $rows[$next->id]['subscription_day'], $rows[$makeup->id]['subscription_day']]);
    }

    public function test_une_course_simple_n_a_pas_de_jour(): void
    {
        $this->booking();

        $row = $this->page()['data'][0];

        $this->assertSame([null, null], [$row['subscription_day'], $row['subscription_total']]);
    }

    // ----- L'ancien écran, et le poids ------------------------------------------

    public function test_l_ancien_appel_garde_son_ordre_et_ses_agents(): void
    {
        $first = $this->booking(['pickup_date' => '2027-03-01', 'created_at' => now()->subDay()]);
        $second = $this->booking(['pickup_date' => '2027-01-05', 'created_at' => now()]);

        $page = $this->page();

        $this->assertSame([$second->id, $first->id], array_column($page['data'], 'id'));
        $this->assertSame([$this->driver->id], array_column($page['drivers'], 'id'));
        $this->assertSame([1, 1, 25, 2], [$page['current_page'], $page['last_page'], $page['per_page'], $page['total']]);
        $this->assertSame([], $this->page('compact=1')['drivers']);
    }

    public function test_le_libelle_d_une_journee_ne_change_pas(): void
    {
        $parent = $this->booking(['is_recurring' => true, 'days' => 3, 'created_at' => '2026-12-01 08:00:00']);
        $child = $this->booking(['parent_booking_id' => $parent->id, 'created_at' => '2026-12-02 01:00:00']);

        $label = collect($this->page()['data'])->firstWhere('id', $child->id)['kind_label'];

        $this->assertSame("Course 2 — Abonn. {$parent->booking_number}", $label);
        $this->assertSame($child->fresh()->subscription_label, $label);
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $add = function (int $count): void {
            foreach (range(1, $count) as $i) {
                $parent = $this->booking(['is_recurring' => true, 'days' => 20, 'pickup_date' => '2027-01-05']);
                $this->booking(['parent_booking_id' => $parent->id, 'pickup_date' => sprintf('2027-01-%02d', 5 + $i)]);
                Booking::factory()->confirmed(Driver::factory()->create())->create(['pickup_date' => '2027-01-05']);
            }
        };
        $path = self::PATH.'?compact=1&filter[state]=upcoming&per_page=100';
        $add(2);
        $before = $this->countQueries($this->token, $path);
        $add(15);

        $this->assertSame($before, $this->countQueries($this->token, $path));
        $this->assertLessThanOrEqual(15, $before);
    }

    /** Une course de chaque statut, plus une seconde en attente : neuf en tout. */
    private function oneOfEach(): void
    {
        foreach (['pending', 'pending', 'awaiting_client', 'cancelled', 'expired', 'missed'] as $status) {
            $this->booking(['status' => $status]);
        }
        foreach (['confirmed', 'in_progress', 'completed'] as $status) {
            $this->booking(['status' => $status, 'driver_id' => $this->driver->id]);
        }
    }

    private function booking(array $attributes = []): Booking
    {
        return Booking::factory()->create($attributes);
    }

    private function page(string $query = ''): array
    {
        return $this->getAs($this->token, self::PATH.($query ? "?{$query}" : ''))->assertOk()->json();
    }
}
