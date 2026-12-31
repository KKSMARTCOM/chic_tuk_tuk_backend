<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Application\Actions\AssignInternalDriver;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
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

/**
 * GET /api/v1/admin/dashboard/todo : les dossiers à traiter.
 *
 * Horloge au jeudi 31 décembre 2026, 10 h au Bénin (9 h UTC) : les heures de départ sont celles du
 * Bénin, un calcul en UTC se tromperait d'une heure.
 */
class DashboardTodoApiTest extends TestCase
{
    use AssertsResponseSnapshots, RefreshDatabase, SignsInAdmins;

    private const PATH = '/admin/dashboard/todo';

    /** Chaque dossier et les permissions qu'il demande, toutes à la fois. */
    private const PERMISSIONS = [
        'booking_unassigned' => ['view-bookings', 'edit-bookings'],
        'bookings_unassigned_more' => ['view-bookings', 'edit-bookings'],
        'vehicle_immobilized' => ['create-drivers', 'view-vehicles'],
        'payments_pending' => ['view-payments', 'edit-payments'],
        'statements_draft' => ['view-remuneration-statements', 'validate-remuneration-statements'],
        'quote_awaiting' => ['view-bookings', 'edit-bookings'],
        'contract_to_settle' => ['view-contracts', 'edit-contracts'],
        'leave_requests' => ['view-leave-requests', 'approve-leave-requests'],
        'driver_start' => ['view-contracts', 'edit-contracts'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31 09:00:00');
    }

    // ----- Un dossier par type -------------------------------------------------

    public function test_une_reservation_sans_agent(): void
    {
        $booking = $this->booking('2026-12-31', '16:30');

        $this->assertSame([$this->todo('booking_unassigned', 'normal', [
            'target_id' => $booking->id, 'label' => 'Cliente S', 'at' => '2026-12-31T16:30:00', 'from' => 'Akpakpa', 'to' => 'Ganhi',
        ])], $this->read());
    }

    public function test_les_departs_retenus_vont_du_passe_a_demain(): void
    {
        $this->booking('2026-12-30', '18:00');
        $this->booking('2027-01-01', '23:00');
        $this->booking('2027-01-02', '00:15');

        $this->assertSame(['2026-12-30T18:00:00', '2027-01-01T23:00:00'], array_column($this->read(), 'at'));
    }

    public function test_six_courses_sans_agent_font_cinq_lignes_et_un_reste(): void
    {
        foreach (range(1, 7) as $hour) {
            $this->booking('2027-01-01', "0{$hour}:00");
        }

        $todos = $this->read();

        $this->assertSame([...array_fill(0, 5, 'booking_unassigned'), 'bookings_unassigned_more'], array_column($todos, 'type'));
        $this->assertSame($this->todo('bookings_unassigned_more', 'normal', ['count' => 2]), $todos[5]);
        $this->assertSame('2027-01-01T05:00:00', $todos[4]['at']);
    }

    /** Une journée d'abonnement revient à son titulaire : aucun bouton d'affectation ne l'accepterait. */
    public function test_une_journee_d_abonnement_sans_agent_n_y_est_pas(): void
    {
        $driver = $this->driver('Titulaire');
        $parent = Booking::factory()->subscriptionParent()->confirmed($driver)->create(['pickup_date' => '2026-12-28']);
        Booking::factory()->subscriptionChild($parent)->create(['pickup_date' => '2026-12-31', 'pickup_time' => '12:00']);
        Booking::factory()->subscriptionChild($parent)->revoked()->create(['pickup_date' => '2026-12-31', 'pickup_time' => '12:00']);
        // L'abonnement lui-même, sans titulaire, attend bien un agent.
        $waiting = Booking::factory()->subscriptionParent()->create(['pickup_date' => '2027-01-01', 'pickup_time' => '07:00']);
        // Et une course déjà prise n'attend plus rien.
        Booking::factory()->confirmed($driver)->create(['pickup_date' => '2026-12-31', 'pickup_time' => '12:00']);

        $this->assertSame([$waiting->id], array_column($this->read(), 'target_id'));
    }

    /** La requête et la règle qui décide du bouton d'affectation disent la même chose de chaque forme de course. */
    public function test_la_requete_des_courses_affectables_suit_la_regle(): void
    {
        $driver = $this->driver('Titulaire');
        $single = Booking::factory()->roundTrip()->create();
        $subscription = Booking::factory()->subscriptionParent()->create();
        $taken = Booking::factory()->subscriptionParent()->confirmed($driver)->linkedToSubscriptionDriver($driver)->create();
        Booking::factory()->returnOf($single)->create();
        Booking::factory()->returnOf($taken)->create();
        Booking::factory()->subscriptionChild($taken)->create();
        Booking::factory()->subscriptionChild($taken)->revoked()->create();
        Booking::factory()->subscriptionParent()->linkedToSubscriptionDriver($driver)->create(['renewed_from_id' => $subscription->id]);
        foreach (['awaiting_client', 'expired', 'missed', 'cancelled'] as $status) {
            Booking::factory()->create(['status' => $status]);
        }

        $expected = Booking::with('parentBooking')->get()->filter(fn (Booking $booking) => BookingLifecycle::canAssignDriver($booking))->modelKeys();

        // Deux abonnements, la course simple et son retour.
        $this->assertCount(4, $expected);
        $this->assertEqualsCanonicalizing($expected, BookingLifecycle::assignable(Booking::query())->pluck('id')->all());
    }

    public function test_une_course_dans_quatre_heures_pile_n_est_pas_urgente(): void
    {
        $this->booking('2026-12-31', '09:59');
        $this->booking('2026-12-31', '13:59');
        $this->booking('2026-12-31', '14:00');

        $this->assertSame(['high', 'high', 'normal'], array_column($this->read(), 'urgency'));
    }

    public function test_un_vehicule_immobilise(): void
    {
        $contract = $this->immobilized('T-0042', '2026-12-23');

        $this->assertSame([$this->todo('vehicle_immobilized', 'medium', [
            // Du mercredi 23 au jeudi 31 : sept jours ouvrés, aujourd'hui compris.
            'target_id' => $contract->vehicle_id, 'label' => 'T-0042', 'count' => 7,
        ])], $this->read());
    }

    public function test_un_vehicule_dont_l_agent_suivant_est_prevu_n_y_est_pas(): void
    {
        $contract = $this->immobilized('T-0042', '2026-12-23');
        DriverContract::factory()->forVehicleContract($contract)->provisional()->create(['driver_id' => $this->driver('Suivant')->id, 'start_date' => '2027-01-04']);

        $this->assertSame([], $this->read());
    }

    /** Un agent le conduit déjà en interne : il n'y a personne à chercher, tant que cela dure. */
    public function test_un_vehicule_repris_en_interne_n_y_est_pas(): void
    {
        $contract = $this->immobilized('T-0042', '2026-12-23');
        $assignment = app(AssignInternalDriver::class)($contract, $this->driver('En interne'), '2026-12-28', null, null);

        $this->assertSame([], $this->read());

        $assignment->update(['end_date' => '2026-12-30']);
        $this->assertSame(['T-0042'], array_column($this->read(), 'label'));
    }

    public function test_un_vehicule_en_panne_ou_dont_le_contrat_est_fini_n_y_est_pas(): void
    {
        VehiclePause::factory()->forContract($this->contract('T-0001'))->ongoing()->create(['reason_type' => 'technical']);
        $this->immobilized('T-0002', '2026-12-23')->update(['status' => 'terminated']);
        VehiclePause::factory()->forContract($this->contract('T-0003'))->create(['reason_type' => 'agent_change', 'end_date' => '2026-12-30']);

        $this->assertSame([], $this->read());
    }

    public function test_les_paiements_en_attente_font_une_seule_ligne(): void
    {
        $contract = $this->contract('T-0001');
        [$one, $two] = [$this->driver('Agent Un'), $this->driver('Agent Deux')];
        $this->payment($contract, $one, 6000);
        $this->payment($contract, $two, 6500);
        $this->payment($contract, $two, 6500);
        $this->payment($contract, $one, 9000, ['status' => 'completed']);

        $this->assertSame([$this->todo('payments_pending', 'normal', ['label' => 'Agent Deux', 'count' => 3, 'amount' => 19000])], $this->read());
    }

    public function test_un_paiement_en_attente_de_commission_ne_compte_pas(): void
    {
        $this->payment($this->contract('T-0001'), $this->driver('Agent Un'), 6000, ['payment_type' => 'commission', 'vehicle_contract_id' => null]);

        $this->assertSame([], $this->read());
    }

    public function test_les_fiches_en_brouillon_font_une_ligne_par_mois(): void
    {
        foreach (['T-0001', 'T-0002'] as $number) {
            RemunerationStatement::factory()->create(['vehicle_contract_id' => $this->contract($number)->id, 'month' => '2026-11-01']);
        }
        RemunerationStatement::factory()->create(['vehicle_contract_id' => $this->contract('T-0003')->id, 'month' => '2026-10-01']);
        RemunerationStatement::factory()->validated()->create(['vehicle_contract_id' => $this->contract('T-0004')->id, 'month' => '2026-09-01']);

        $this->assertSame([
            $this->todo('statements_draft', 'normal', ['count' => 1, 'month' => '2026-10']),
            $this->todo('statements_draft', 'normal', ['count' => 2, 'month' => '2026-11']),
        ], $this->read());
    }

    public function test_un_devis_en_attente_du_client(): void
    {
        $quote = $this->booking('2027-01-20', '08:00', ['status' => 'awaiting_client', 'client_name' => 'Société K', 'round_trip' => true]);
        Booking::factory()->returnOf($quote)->create(['status' => 'awaiting_client']);

        $this->assertSame([$this->todo('quote_awaiting', 'normal', [
            'target_id' => $quote->id, 'label' => 'Société K', 'at' => '2027-01-20T08:00:00',
            'from' => $quote->from_location, 'to' => $quote->to_location,
        ])], $this->read());
    }

    public function test_un_contrat_proprietaire_a_solder(): void
    {
        $ready = $this->contract('T-0001', ['revenue_reached_month' => '2026-11-01', 'charges_reached_month' => '2026-12-01']);
        $this->contract('T-0002', ['revenue_reached_month' => '2026-11-01']);
        $this->contract('T-0003', ['revenue_reached_month' => '2026-11-01', 'charges_reached_month' => '2026-12-01', 'status' => 'completed']);

        $this->assertSame([$this->todo('contract_to_settle', 'normal', ['target_id' => $ready->id, 'label' => 'T-0001'])], $this->read());
    }

    public function test_les_demandes_de_pause_font_une_seule_ligne(): void
    {
        LeaveRequest::factory()->pending()->create(['driver_id' => $this->driver('Agent Un')->id, 'created_at' => '2026-12-28 08:00:00']);
        LeaveRequest::factory()->pending()->create(['driver_id' => $this->driver('Agent Deux')->id, 'created_at' => '2026-12-29 08:00:00']);
        LeaveRequest::factory()->ongoing()->create(['driver_id' => $this->driver('Agent Trois')->id]);

        $this->assertSame([$this->todo('leave_requests', 'normal', ['label' => 'Agent Un, Agent Deux', 'count' => 2])], $this->read());
    }

    public function test_un_debut_d_agent_a_confirmer_le_jour_meme_compris(): void
    {
        $late = $this->provisional('T-0001', 'Agent Un', '2026-12-29');
        $today = $this->provisional('T-0002', 'Agent Deux', '2026-12-31');
        $this->provisional('T-0003', 'Agent Trois', '2027-01-01');

        $this->assertSame([
            $this->todo('driver_start', 'normal', ['target_id' => $late->id, 'label' => 'Agent Un', 'at' => '2026-12-29']),
            $this->todo('driver_start', 'normal', ['target_id' => $today->id, 'label' => 'Agent Deux', 'at' => '2026-12-31']),
        ], $this->read());
    }

    // ----- Ordre ---------------------------------------------------------------

    public function test_l_ordre_des_dossiers(): void
    {
        $this->seedEverything();

        $response = $this->getAs($this->adminToken($this->allPermissions()), self::PATH)->assertOk();

        $this->assertSame([
            // Le plus urgent d'abord, par heure de départ.
            ['booking_unassigned', 'high'], ['booking_unassigned', 'high'],
            ['vehicle_immobilized', 'medium'], ['vehicle_immobilized', 'medium'],
            ['booking_unassigned', 'normal'], ['booking_unassigned', 'normal'], ['booking_unassigned', 'normal'],
            ['bookings_unassigned_more', 'normal'],
            ['payments_pending', 'normal'], ['statements_draft', 'normal'], ['quote_awaiting', 'normal'],
            ['contract_to_settle', 'normal'], ['leave_requests', 'normal'], ['driver_start', 'normal'],
        ], array_map(fn (array $todo) => [$todo['type'], $todo['urgency']], $response->json()));
        $this->assertSame(['2026-12-30T20:00:00', '2026-12-31T11:00:00'], array_slice(array_column($response->json(), 'at'), 0, 2));
        // Les plus longs arrêts d'abord.
        $this->assertSame(['T-0902', 'T-0901'], array_column(array_slice($response->json(), 2, 2), 'label'));
        $this->snapshot('dashboard-responses', 'todo', $response);
    }

    /** Six départs urgents : la ligne des autres reste en tête, elle cache un départ urgent. */
    public function test_le_reste_est_urgent_quand_il_cache_un_depart_urgent(): void
    {
        foreach (range(0, 5) as $minute) {
            $this->booking('2026-12-31', "11:0{$minute}");
        }
        $this->immobilized('T-0001', '2026-12-23');

        $todos = $this->read();

        $this->assertSame(['bookings_unassigned_more', 'high'], [$todos[5]['type'], $todos[5]['urgency']]);
        $this->assertSame('vehicle_immobilized', $todos[6]['type']);
    }

    // ----- Droits --------------------------------------------------------------

    /** @return array<string, array{string, string}> */
    public static function eachPermission(): array
    {
        $cases = [];
        foreach (self::PERMISSIONS as $type => $permissions) {
            foreach ($permissions as $permission) {
                $cases["{$type} sans {$permission}"] = [$type, $permission];
            }
        }

        return $cases;
    }

    #[DataProvider('eachPermission')]
    public function test_un_dossier_disparait_sans_chacune_de_ses_permissions(string $type, string $missing): void
    {
        $this->seedEverything();

        $with = $this->getAs($this->adminToken(['view-dashboard', ...self::PERMISSIONS[$type]]), self::PATH)->assertOk();
        $this->assertContains($type, array_column($with->json(), 'type'));

        $without = $this->getAs($this->adminToken(array_values(array_diff($this->allPermissions(), [$missing]))), self::PATH)->assertOk();
        $this->assertNotContains($type, array_column($without->json(), 'type'));
    }

    public function test_sans_aucun_droit_d_agir_la_liste_est_vide(): void
    {
        $this->seedEverything();

        $this->getAs($this->adminToken(['view-dashboard']), self::PATH)->assertOk()->assertExactJson([]);
        $this->getAs($this->adminToken(['edit-bookings']), self::PATH)->assertForbidden();
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $token = $this->adminToken($this->allPermissions());
        $this->seedEverything();
        $before = $this->countQueries($token, self::PATH);
        foreach (range(1, 6) as $n) {
            $this->seedEverything("1{$n}");
        }

        $this->assertSame($before, $this->countQueries($token, self::PATH));
    }

    // ----- Données -------------------------------------------------------------

    /** Au moins un dossier de chaque type. */
    private function seedEverything(string $prefix = '09'): void
    {
        $this->booking('2026-12-31', '11:00');
        $this->booking('2026-12-30', '20:00');
        foreach (['18:00', '19:00', '20:00', '21:00', '22:00'] as $time) {
            $this->booking('2026-12-31', $time);
        }
        $this->immobilized("T-{$prefix}01", '2026-12-29');
        $this->immobilized("T-{$prefix}02", '2026-12-22');
        $this->payment($this->contract("T-{$prefix}03"), $this->driver('Agent en retard'), 6500);
        RemunerationStatement::factory()->create(['vehicle_contract_id' => $this->contract("T-{$prefix}04")->id, 'month' => '2026-11-01']);
        $this->booking('2027-01-20', '08:00', ['status' => 'awaiting_client']);
        $this->contract("T-{$prefix}05", ['revenue_reached_month' => '2026-11-01', 'charges_reached_month' => '2026-12-01']);
        LeaveRequest::factory()->pending()->create(['driver_id' => $this->driver('Agent fatigué')->id]);
        $this->provisional("T-{$prefix}06", 'Agent attendu', '2026-12-29');
    }

    /** @param  array<string, mixed>  $values */
    private function booking(string $date, string $time, array $values = []): Booking
    {
        return Booking::factory()->create(['pickup_date' => $date, 'pickup_time' => $time, 'client_name' => 'Cliente S', 'from_location' => 'Akpakpa', 'to_location' => 'Ganhi', ...$values]);
    }

    private function immobilized(string $number, string $since): VehicleContract
    {
        $contract = $this->contract($number);
        VehiclePause::factory()->forContract($contract)->ongoing()->create(['start_date' => $since, 'reason_type' => 'agent_change']);

        return $contract;
    }

    /** @param  array<string, mixed>  $values */
    private function contract(string $number, array $values = []): VehicleContract
    {
        $owner = User::factory()->profil(Profil::Owner)->create(['name' => "Propriétaire {$number}"]);
        $vehicle = Vehicle::factory()->create(['vehicle_number' => $number, 'owner_id' => $owner->id]);

        return VehicleContract::factory()->forVehicle($vehicle)->create(['start_date' => '2026-08-03', ...$values]);
    }

    private function provisional(string $number, string $driver, string $start): DriverContract
    {
        return DriverContract::factory()->forVehicleContract($this->contract($number))->provisional()->create(['driver_id' => $this->driver($driver)->id, 'start_date' => $start]);
    }

    private function driver(string $name): Driver
    {
        return Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name])->id]);
    }

    /** @param  array<string, mixed>  $values */
    private function payment(VehicleContract $contract, Driver $driver, int $amount, array $values = []): void
    {
        Payment::factory()->onDay('2026-12-30')->status('pending')->create(['vehicle_contract_id' => $contract->id, 'driver_id' => $driver->id, 'amount' => $amount, ...$values]);
    }

    // ----- Lecture -------------------------------------------------------------

    /** @return list<string> */
    private function allPermissions(): array
    {
        return array_values(array_unique(['view-dashboard', ...array_merge(...array_values(self::PERMISSIONS))]));
    }

    /** @return list<array<string, mixed>> */
    private function read(): array
    {
        return $this->getAs($this->adminToken($this->allPermissions()), self::PATH)->assertOk()->json();
    }

    /**
     * Un dossier complet : ce qui ne lui sert pas vaut `null`.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function todo(string $type, string $urgency, array $values): array
    {
        return array_merge(['type' => $type, 'urgency' => $urgency, 'target_id' => null, 'label' => null, 'at' => null, 'from' => null, 'to' => null, 'count' => null, 'amount' => null, 'month' => null], $values);
    }
}
