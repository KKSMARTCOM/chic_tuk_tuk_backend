<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/**
 * GET /api/v1/admin/dashboard/bookings et /subscriptions : les départs d'un jour et les abonnements
 * à renouveler. Horloge au jeudi 31 décembre 2026.
 */
class DashboardBookingsApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const DAY = '/admin/dashboard/bookings';

    private const SUBSCRIPTIONS = '/admin/dashboard/subscriptions';

    private const ALL = ['view-dashboard', 'view-bookings', 'edit-bookings', 'create-bookings', 'view-drivers'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 10:00:00');
    }

    // ----- Les départs d'un jour -----------------------------------------------

    public function test_les_departs_du_jour_par_heure(): void
    {
        $driver = $this->driver('Agent Un');
        $late = $this->booking('2026-12-31', '18:30');
        $early = $this->booking('2026-12-31', '07:00', ['driver_id' => $driver->id, 'status' => 'completed']);
        $parent = $this->subscription('Abonnée', ['pickup_date' => '2026-12-21']);
        Booking::factory()->subscriptionChild($parent)->create(['pickup_date' => '2026-12-31', 'pickup_time' => '12:00', 'client_name' => 'Abonnée', 'from_location' => 'Akpakpa', 'to_location' => 'Ganhi']);

        $response = $this->getAs($this->adminToken(self::ALL), self::DAY)->assertOk()->assertJsonCount(3)
            ->assertJsonPath('0', [
                'id' => $early->id, 'booking_number' => $early->booking_number, 'pickup_at' => '2026-12-31T07:00:00',
                'from' => 'Akpakpa', 'to' => 'Ganhi', 'client' => 'Cliente S', 'driver' => ['id' => $driver->id, 'name' => 'Agent Un'],
                'status' => 'completed', 'subscription' => false, 'can_assign' => false,
            ])
            // Une journée d'abonnement revient à son titulaire : pas de bouton.
            ->assertJsonPath('1.subscription', true)->assertJsonPath('1.driver', null)->assertJsonPath('1.can_assign', false)
            ->assertJsonPath('2.id', $late->id)->assertJsonPath('2.can_assign', true);
        $this->snapshot('dashboard-responses', 'bookings', $response);
    }

    public function test_les_courses_annulees_et_expirees_n_y_sont_pas(): void
    {
        foreach (['cancelled', 'expired', 'missed', 'in_progress'] as $status) {
            $this->booking('2026-12-31', '08:00', ['status' => $status]);
        }

        $this->assertEqualsCanonicalizing(['missed', 'in_progress'], array_column($this->read(self::DAY), 'status'));
    }

    public function test_demain_ne_montre_que_demain(): void
    {
        $this->booking('2026-12-31', '08:00');
        $tomorrow = $this->booking('2027-01-01', '08:00');
        $this->booking('2027-01-02', '08:00');

        $this->assertSame([$tomorrow->id], array_column($this->read(self::DAY.'?day=tomorrow'), 'id'));
    }

    public function test_minuit_se_lit_au_benin(): void
    {
        Carbon::setTestNow('2026-12-30 23:30:00');
        $this->booking('2026-12-30', '08:00');
        $today = $this->booking('2026-12-31', '08:00');

        $this->assertSame([$today->id], array_column($this->read(self::DAY.'?day=today'), 'id'));
    }

    public function test_un_jour_inconnu_repond_422(): void
    {
        $token = $this->adminToken(self::ALL);

        $this->getAs($token, self::DAY.'?day=hier')->assertUnprocessable()->assertJsonValidationErrors('day');
        $this->getAs($token, self::DAY.'?day[]=today')->assertUnprocessable()->assertJsonValidationErrors('day');
    }

    public function test_les_departs_suivent_les_permissions(): void
    {
        $this->booking('2026-12-31', '08:00');
        $this->booking('2026-12-31', '09:00', ['driver_id' => $this->driver('Agent Un')->id, 'status' => 'confirmed']);

        $this->getAs($this->adminToken(['view-dashboard', 'view-bookings']), self::DAY)->assertOk()
            ->assertJsonPath('0.can_assign', false)
            ->assertJsonPath('1.driver', ['id' => null, 'name' => 'Agent Un']);
        $this->getAs($this->adminToken(['view-dashboard']), self::DAY)->assertForbidden();
        $this->getAs($this->adminToken(['view-bookings']), self::DAY)->assertForbidden();
    }

    // ----- Les abonnements à renouveler ----------------------------------------

    public function test_les_finis_d_abord_puis_par_jours_restants(): void
    {
        $eight = $this->subscription('Huit jours', ['remaining_days' => 8]);
        $last = $this->subscription('Dernier jour', ['remaining_days' => 1]);
        $this->day($last, '2026-12-31', 'pending');
        $ended = $this->finished('Fini', '2026-12-29');
        $endedFirst = $this->finished('Fini avant', '2026-12-24');
        $this->subscription('Onze jours', ['remaining_days' => 11]);
        $this->subscription('Dix jours', ['remaining_days' => 10]);

        $response = $this->getAs($this->adminToken(self::ALL), self::SUBSCRIPTIONS)->assertOk();

        $this->assertSame(['Fini', 'Fini avant', 'Dernier jour', 'Huit jours', 'Dix jours'], array_column($response->json(), 'client'));
        $response->assertJsonPath('0', ['id' => $ended->id, 'booking_number' => $ended->booking_number, 'client' => 'Fini', 'remaining_days' => 0, 'ended_on' => '2026-12-29', 'can_renew' => true])
            ->assertJsonPath('1.id', $endedFirst->id)
            ->assertJsonPath('2', ['id' => $last->id, 'booking_number' => $last->booking_number, 'client' => 'Dernier jour', 'remaining_days' => 1, 'ended_on' => null, 'can_renew' => false])
            ->assertJsonPath('3.id', $eight->id)->assertJsonPath('3.can_renew', false);
        $this->snapshot('dashboard-responses', 'subscriptions', $response);
    }

    public function test_un_abonnement_fini_depuis_13_jours_y_est_et_14_non(): void
    {
        $this->finished('Treize', '2026-12-18');
        $this->finished('Quatorze', '2026-12-17');

        $this->assertSame(['Treize'], array_column($this->read(self::SUBSCRIPTIONS), 'client'));
    }

    /** Un trajet à rattraper : l'abonnement n'est pas fini, même si son dernier jour est passé. */
    public function test_un_abonnement_qui_doit_un_rattrapage_n_est_pas_fini(): void
    {
        $this->finished('Rattrapage', '2026-12-10')->update(['makeup_go_count' => 1]);

        $this->assertSame([['Rattrapage', 1, null, false]], array_map(
            fn (array $row) => [$row['client'], $row['remaining_days'], $row['ended_on'], $row['can_renew']],
            $this->read(self::SUBSCRIPTIONS),
        ));
    }

    public function test_un_abonnement_resilie_renouvele_ou_pas_commence_n_y_est_pas(): void
    {
        $this->finished('Résilié', '2026-12-29')->update(['subscription_terminated_at' => '2026-12-29 12:00:00']);
        $renewed = $this->finished('Renouvelé', '2026-12-29');
        $this->subscription('Pas commencé', ['status' => 'confirmed', 'remaining_days' => 5, 'renewed_from_id' => $renewed->id]);
        $this->subscription('Annulé', ['status' => 'cancelled', 'remaining_days' => 5]);
        $this->booking('2026-12-30', '08:00', ['status' => 'completed']);
        $this->finished('Premier jour manqué', '2026-12-29')->update(['status' => 'missed']);

        $this->assertSame(['Premier jour manqué'], array_column($this->read(self::SUBSCRIPTIONS), 'client'));
    }

    public function test_renouveler_demande_les_deux_permissions(): void
    {
        $this->finished('Fini', '2026-12-29');

        foreach (['create-bookings', 'edit-bookings'] as $missing) {
            $this->getAs($this->adminToken(array_values(array_diff(self::ALL, [$missing]))), self::SUBSCRIPTIONS)->assertOk()
                ->assertJsonPath('0.client', 'Fini')->assertJsonPath('0.can_renew', false);
        }
        $this->getAs($this->adminToken(['view-dashboard']), self::SUBSCRIPTIONS)->assertForbidden();
        $this->getAs($this->adminToken(['view-bookings']), self::SUBSCRIPTIONS)->assertForbidden();
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $token = $this->adminToken(self::ALL);
        $seed = function (int $times): void {
            foreach (range(1, $times) as $n) {
                $driver = $this->driver("Agent {$n}");
                $running = $this->subscription("En cours {$n}", ['remaining_days' => 4]);
                $this->day($running, '2026-12-31', 'confirmed', $driver);
                $this->finished("Fini {$n}", '2026-12-29');
                $this->booking('2026-12-31', '08:00', ['driver_id' => $driver->id, 'status' => 'confirmed', 'client_name' => null]);
            }
        };
        $seed(1);
        $before = [$this->countQueries($token, self::DAY), $this->countQueries($token, self::SUBSCRIPTIONS)];
        $seed(9);

        $this->assertSame($before, [$this->countQueries($token, self::DAY), $this->countQueries($token, self::SUBSCRIPTIONS)]);
        $this->getAs($token, self::DAY)->assertJsonCount(20);
        $this->getAs($token, self::SUBSCRIPTIONS)->assertJsonCount(20);
    }

    protected function volatileKeys(): array
    {
        return ['booking_number'];
    }

    // ----- Données -------------------------------------------------------------

    /** @param  array<string, mixed>  $values */
    private function booking(string $date, string $time, array $values = []): Booking
    {
        return Booking::factory()->create(['pickup_date' => $date, 'pickup_time' => $time, 'client_name' => 'Cliente S', 'from_location' => 'Akpakpa', 'to_location' => 'Ganhi', ...$values]);
    }

    /**
     * Un abonnement dont le premier jour est fait.
     *
     * @param  array<string, mixed>  $values
     */
    private function subscription(string $client, array $values = []): Booking
    {
        return Booking::factory()->subscriptionParent()->create(['client_name' => $client, 'status' => 'completed', 'pickup_date' => '2026-12-01', ...$values]);
    }

    /** Un abonnement dont le dernier jour est fait. */
    private function finished(string $client, string $lastDay): Booking
    {
        $parent = $this->subscription($client, ['remaining_days' => 1]);
        $this->day($parent, '2026-12-02', 'completed');
        $this->day($parent, $lastDay, 'completed');

        return $parent;
    }

    private function day(Booking $parent, string $date, string $status, ?Driver $driver = null): void
    {
        Booking::factory()->subscriptionChild($parent)->create(['pickup_date' => $date, 'status' => $status, 'driver_id' => $driver?->id]);
    }

    private function driver(string $name): Driver
    {
        return Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
    }

    /** @return list<array<string, mixed>> */
    private function read(string $path): array
    {
        return $this->getAs($this->adminToken(self::ALL), $path)->assertOk()->json();
    }
}
