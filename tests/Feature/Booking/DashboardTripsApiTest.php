<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/**
 * GET /api/v1/admin/dashboard/trips et /trips/path : les courses par quartier, et le tracé d'un
 * trajet le long des rues. Horloge au jeudi 31 décembre 2026.
 */
class DashboardTripsApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/trips';

    private const ALL = ['view-dashboard', 'view-bookings'];

    private const AGLA = [6.37547, 2.36923];

    private const GANHI = [6.35476, 2.43810];

    private const AKPAKPA = [6.35886, 2.45563];

    /** Hors de tout quartier de la liste. */
    private const PORTO_NOVO = [6.4969, 2.6289];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 10:00:00');
        Cache::flush();
    }

    // ----- Les trajets d'une période -------------------------------------------

    public function test_les_trajets_et_le_hors_carte_font_le_total(): void
    {
        $this->rides(3, self::AGLA, self::GANHI);
        $this->rides(1, self::GANHI, self::AGLA);
        $this->rides(1, self::AKPAKPA, self::GANHI);
        // Une course dans un même quartier est un trajet comme un autre.
        $this->rides(1, self::AKPAKPA, self::AKPAKPA);
        $this->rides(2, self::AGLA, self::PORTO_NOVO);

        $response = $this->getAs($this->adminToken(self::ALL), self::PATH.'?from=2026-12-01&to=2026-12-31')->assertOk()
            ->assertExactJson([
                'from' => '2026-12-01', 'to' => '2026-12-31', 'total' => 8, 'off_map' => 2,
                'places' => [
                    ['name' => 'Ganhi', 'lat' => 6.35476, 'lng' => 2.4381, 'departures' => 1, 'arrivals' => 4],
                    ['name' => 'Agla', 'lat' => 6.37547, 'lng' => 2.36923, 'departures' => 3, 'arrivals' => 1],
                    ['name' => 'Akpakpa', 'lat' => 6.35886, 'lng' => 2.45563, 'departures' => 2, 'arrivals' => 1],
                ],
                'routes' => [
                    ['from' => 'Agla', 'to' => 'Ganhi', 'count' => 3],
                    ['from' => 'Akpakpa', 'to' => 'Akpakpa', 'count' => 1],
                    ['from' => 'Akpakpa', 'to' => 'Ganhi', 'count' => 1],
                    ['from' => 'Ganhi', 'to' => 'Agla', 'count' => 1],
                ],
            ]);
        $this->assertSame($response->json('total'), array_sum(array_column($response->json('routes'), 'count')) + $response->json('off_map'));
        $this->snapshot('dashboard-responses', 'trips', $response);
    }

    public function test_une_course_sans_position_compte_hors_carte(): void
    {
        $this->rides(1, self::AGLA, [null, null]);
        $this->rides(1, [null, null], self::GANHI);

        $trips = $this->read('?from=2026-12-01');

        $this->assertSame([2, 2, [], []], [$trips['total'], $trips['off_map'], $trips['places'], $trips['routes']]);
    }

    public function test_seules_les_courses_terminees_de_la_periode_comptent(): void
    {
        $this->rides(1, self::AGLA, self::GANHI, ['completed_at' => '2026-12-10 09:00:00']);
        // Finie à 0 h 30 au Bénin le 11 : elle est du 11.
        $this->rides(1, self::AGLA, self::GANHI, ['completed_at' => '2026-12-10 23:30:00']);
        $this->rides(1, self::AGLA, self::GANHI, ['completed_at' => '2026-12-10 09:00:00', 'status' => 'cancelled']);
        $this->rides(1, self::AGLA, self::GANHI, ['completed_at' => null, 'pickup_date' => '2026-12-10']);

        $this->assertSame(2, $this->read('?from=2026-12-10&to=2026-12-10')['total']);
        $this->assertSame(3, $this->read()['total']);
        $this->assertSame('2026-12-10', $this->read()['from']);
    }

    public function test_les_trajets_demandent_view_bookings_et_une_periode_possible(): void
    {
        $this->getAs($this->adminToken(['view-dashboard']), self::PATH)->assertForbidden();
        $this->getAs($this->adminToken(['view-bookings']), self::PATH)->assertForbidden();
        $this->getAs($this->adminToken(self::ALL), self::PATH.'?from=2026-12-31&to=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('to');
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $token = $this->adminToken(self::ALL);
        $this->rides(1, self::AGLA, self::GANHI);
        $before = $this->countQueries($token, self::PATH);
        $this->rides(12, self::GANHI, self::AKPAKPA);

        $this->assertSame($before, $this->countQueries($token, self::PATH));
    }

    // ----- Le tracé ------------------------------------------------------------

    public function test_le_trace_n_est_demande_qu_une_fois(): void
    {
        Http::fake(['*' => Http::response($this->geojson([[2.36923, 6.37547], [2.4000012, 6.36], [2.4381, 6.35476]]))]);
        $token = $this->adminToken(self::ALL);

        $response = $this->getAs($token, self::PATH.'/path?from=Agla&to=Ganhi')->assertOk()
            ->assertExactJson(['coordinates' => [[6.37547, 2.36923], [6.36, 2.4], [6.35476, 2.4381]]]);
        $this->getAs($token, self::PATH.'/path?from=Agla&to=Ganhi')->assertOk()->assertExactJson($response->json());

        Http::assertSentCount(1);
        // Les deux positions de la liste, longitude d'abord, et rien d'autre.
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.heigit.org/openrouteservice/v2/directions/driving-car/geojson'
            && $request->data() === ['coordinates' => [[2.36923, 6.37547], [2.4381, 6.35476]], 'radiuses' => [2000, 2000]]);
        $this->snapshot('dashboard-responses', 'trip-path', $response);
    }

    public function test_un_trace_en_echec_rend_null_et_sera_redemande(): void
    {
        Http::fakeSequence()->push(['error' => 'quota'], 429)->pushFailedConnection()->push([], 200)->push($this->geojson([[2.36923, 6.37547], [2.4381, 6.35476]]));
        $token = $this->adminToken(self::ALL);

        foreach (range(1, 3) as $attempt) {
            $this->getAs($token, self::PATH.'/path?from=Agla&to=Ganhi')->assertOk()->assertExactJson(['coordinates' => null]);
        }
        $this->getAs($token, self::PATH.'/path?from=Agla&to=Ganhi')->assertOk()->assertJsonCount(2, 'coordinates');
        Http::assertSentCount(4);
    }

    /** Aller et revenir ne suivent pas toujours les mêmes rues. */
    public function test_le_retour_a_son_propre_trace(): void
    {
        Http::fake(['*' => Http::response($this->geojson([[2.36923, 6.37547], [2.4381, 6.35476]]))]);
        $token = $this->adminToken(self::ALL);

        $this->getAs($token, self::PATH.'/path?from=Agla&to=Ganhi')->assertOk();
        $this->getAs($token, self::PATH.'/path?from=Ganhi&to=Agla')->assertOk();

        Http::assertSentCount(2);
    }

    public function test_un_trajet_dans_un_meme_quartier_n_a_pas_de_trace(): void
    {
        Http::fake();

        $this->getAs($this->adminToken(self::ALL), self::PATH.'/path?from=Agla&to=Agla')->assertOk()->assertExactJson(['coordinates' => null]);
        Http::assertNothingSent();
    }

    public function test_un_quartier_inconnu_repond_422(): void
    {
        Http::fake();
        $token = $this->adminToken(self::ALL);

        $this->getAs($token, self::PATH.'/path?from=Agla&to=Paris')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getAs($token, self::PATH.'/path?to=Ganhi')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getAs($token, self::PATH.'/path?from[]=Agla&to=Ganhi')->assertUnprocessable()->assertJsonValidationErrors('from');
        $this->getAs($this->adminToken(['view-dashboard']), self::PATH.'/path?from=Agla&to=Ganhi')->assertForbidden();
        Http::assertNothingSent();
    }

    // ----- Données -------------------------------------------------------------

    /**
     * @param  array{float|null, float|null}  $from
     * @param  array{float|null, float|null}  $to
     * @param  array<string, mixed>  $values
     */
    private function rides(int $count, array $from, array $to, array $values = []): void
    {
        Booking::factory()->count($count)->create([
            'status' => 'completed', 'completed_at' => '2026-12-15 09:00:00', 'pickup_date' => '2026-12-15',
            'from_lat' => $from[0], 'from_lng' => $from[1], 'to_lat' => $to[0], 'to_lng' => $to[1], ...$values,
        ]);
    }

    /**
     * @param  list<array{float, float}>  $coordinates
     * @return array<string, mixed>
     */
    private function geojson(array $coordinates): array
    {
        return ['type' => 'FeatureCollection', 'features' => [['type' => 'Feature', 'geometry' => ['type' => 'LineString', 'coordinates' => $coordinates]]]];
    }

    /** @return array<string, mixed> */
    private function read(string $query = ''): array
    {
        return $this->getAs($this->adminToken(self::ALL), self::PATH.$query)->assertOk()->json();
    }
}
