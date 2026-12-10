<?php

namespace Tests\Feature\Notification;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Booking\Application\Notifications\BookingNotifications;
use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Application\Notifications\WorkforceNotifications;
use App\Domains\Notification\Application\Notifier;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

/**
 * Qui reçoit quoi — la règle arrêtée le 2026-09-21, verrouillée.
 *
 * Ces tests ne vérifient PAS que « quelqu'un a été prévenu » : ils vérifient qui, et
 * surtout **qui ne l'a pas été**. C'est l'assertion négative qui compte — un routage
 * trop large ne casse rien de visible, il noie simplement les destinataires jusqu'à ce
 * qu'ils coupent les notifications.
 *
 * On observe la TABLE `notifications` et non les envois Firebase : la trace en base est
 * écrite pour chaque destinataire, avec ou sans appareil enregistré, et c'est elle qui
 * dit la vérité sur le routage.
 */
class NotificationRoutingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin1;

    private User $admin2;

    private User $agent;

    private User $autreAgent;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();

        // Firebase n'est jamais joint : seul le routage nous intéresse.
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());

        $this->admin1 = User::factory()->profil(Profil::Admin)->create(['name' => 'Admin Un']);
        $this->admin2 = User::factory()->profil(Profil::Admin)->create(['name' => 'Admin Deux']);
        $this->agent = User::factory()->profil(Profil::Driver)->create(['name' => 'Awa Dossou']);
        $this->autreAgent = User::factory()->profil(Profil::Driver)->create(['name' => 'Kofi Mensah']);
        $this->proprietaire = User::factory()->profil(Profil::Owner)->create(['name' => 'Propriétaire']);
    }

    private function notifier(): Notifier
    {
        return app(Notifier::class);
    }

    private function bookingNotifications(): BookingNotifications
    {
        return app(BookingNotifications::class);
    }

    private function financeNotifications(): FinanceNotifications
    {
        return app(FinanceNotifications::class);
    }

    private function fleetNotifications(): FleetNotifications
    {
        return app(FleetNotifications::class);
    }

    private function workforceNotifications(): WorkforceNotifications
    {
        return app(WorkforceNotifications::class);
    }

    /** @return list<string> les noms des destinataires, triés */
    private function destinataires(): array
    {
        return Notification::with('user')->get()
            ->map(fn (Notification $n) => $n->user?->name ?? '?')
            ->sort()->values()->all();
    }

    private function course(): Booking
    {
        return Booking::factory()->create(['booking_number' => 'CTT-12345678']);
    }

    // ----- Actions d'agent : les administrateurs -----------------------------

    public function test_une_course_acceptee_previent_les_administrateurs_et_eux_seuls(): void
    {
        $this->bookingNotifications()->bookingAccepted($this->course(), $this->agent);

        $this->assertSame(['Admin Deux', 'Admin Un'], $this->destinataires());
    }

    public function test_l_agent_qui_agit_n_est_pas_prevenu_de_sa_propre_action(): void
    {
        // Un accusé de réception de son propre geste est du bruit, et le bruit finit par
        // faire couper les notifications.
        $this->bookingNotifications()->bookingAccepted($this->course(), $this->agent);

        $this->assertDatabaseMissing('notifications', ['user_id' => $this->agent->id]);
    }

    public function test_les_quatre_autres_actions_d_agent_suivent_la_meme_regle(): void
    {
        $course = $this->course();

        $this->bookingNotifications()->bookingStarted($course, $this->agent);
        $this->bookingNotifications()->bookingCompleted($course, $this->agent);
        $this->bookingNotifications()->bookingCancelled($course, $this->agent, 'Client absent');
        $this->bookingNotifications()->subscriptionRevoked($course, $this->agent);

        // Quatre événements, deux administrateurs : huit notifications, et aucune ailleurs.
        $this->assertSame(8, Notification::count());
        $this->assertSame(8, Notification::whereIn('user_id', [$this->admin1->id, $this->admin2->id])->count());
    }

    public function test_le_motif_d_annulation_voyage_avec_la_notification(): void
    {
        // Sans le motif, l'administrateur doit ouvrir la course pour savoir ce qui s'est
        // passé — ce que la notification est justement censée lui épargner.
        $this->bookingNotifications()->bookingCancelled($this->course(), $this->agent, 'Client absent');

        $this->assertStringContainsString('Client absent', Notification::first()->message);
    }

    public function test_une_nouvelle_reservation_previent_les_agents_e_t_les_administrateurs(): void
    {
        // ⚠️ Les administrateurs ont été ajoutés le 2026-09-22 : ils ne voyaient une
        // nouvelle réservation qu'en ouvrant l'application, alors que ce sont eux qui
        // affectent les courses qu'aucun agent ne prend.
        $this->bookingNotifications()->bookingCreated($this->course());

        $this->assertSame(
            ['Admin Deux', 'Admin Un', 'Awa Dossou', 'Kofi Mensah'],
            $this->destinataires()
        );
    }

    public function test_agents_et_administrateurs_ne_recoivent_pas_le_meme_message(): void
    {
        /*
         * ⚠️ Deux publics, deux messages, deux destinations. L'agent est INVITÉ à prendre
         * la course et repart vers les courses disponibles ; l'administrateur est INFORMÉ
         * qu'elle est arrivée et repart vers son dossier. Un envoi commun aurait renvoyé
         * les administrateurs vers un écran d'agent que leur jeton refuse.
         */
        $course = $this->course();

        $this->bookingNotifications()->bookingCreated($course);

        $parPersonne = Notification::with('user')->get()->keyBy(fn ($n) => $n->user->name);

        $this->assertSame('/driver/bookings/available', $parPersonne['Awa Dossou']->data['url']);
        $this->assertSame("/admin/bookings/{$course->id}", $parPersonne['Admin Un']->data['url']);
    }

    public function test_une_course_rouverte_previent_l_agent_seul(): void
    {
        // ⚠️ Son gain lui a été retiré et sa commission effacée : c'est sur SON compte que
        // cela change quelque chose. Les administrateurs n'en sont pas informés — c'est
        // l'un d'eux qui vient d'agir, comme pour une pause qu'ils valident.
        // `$this->agent` est un COMPTE : la course pointe vers l'AGENT, qu'il faut créer.
        $driver = Driver::factory()->create(['user_id' => $this->agent->id]);
        $course = $this->course();
        $course->update(['driver_id' => $driver->id, 'status' => 'completed']);

        $this->bookingNotifications()->bookingReopened($course->refresh());

        $this->assertSame([$this->agent->name], $this->destinataires());
    }

    // ----- Pauses agent ------------------------------------------------------

    public function test_une_demande_de_pause_remonte_aux_administrateurs(): void
    {
        $this->workforceNotifications()->leaveRequested($this->demandeDe($this->agent));

        $this->assertSame(['Admin Deux', 'Admin Un'], $this->destinataires());
    }

    public function test_une_pause_validee_previent_l_agent_seul_et_jamais_les_administrateurs(): void
    {
        // ⚠️ Le point le plus facile à rater. « Les administrateurs sont prévenus de
        // toutes les actions agent » ne veut pas dire qu'ils reçoivent tout : ici c'est
        // l'un d'eux qui vient de valider.
        $this->workforceNotifications()->leaveApproved($this->demandeDe($this->agent));

        $this->assertSame(['Awa Dossou'], $this->destinataires());
    }

    public function test_une_pause_refusee_porte_son_motif_a_l_agent(): void
    {
        $demande = $this->demandeDe($this->agent);
        $demande->update(['status' => 'rejected', 'rejection_reason' => 'Période trop chargée']);

        $this->workforceNotifications()->leaveRejected($demande->refresh());

        $this->assertSame(['Awa Dossou'], $this->destinataires());
        $this->assertStringContainsString('Période trop chargée', Notification::first()->message);
    }

    public function test_un_autre_agent_n_est_jamais_prevenu_d_une_pause(): void
    {
        $this->workforceNotifications()->leaveApproved($this->demandeDe($this->agent));

        $this->assertDatabaseMissing('notifications', ['user_id' => $this->autreAgent->id]);
    }

    // ----- Pauses véhicule ---------------------------------------------------

    public function test_une_pause_vehicule_previent_le_proprietaire_avec_le_motif(): void
    {
        // Le motif est le cœur du message : un propriétaire qui voit son véhicule à
        // l'arrêt sans savoir pourquoi appelle l'administration.
        $this->fleetNotifications()->vehiclePaused($this->pauseVehicule('technical', 'Boîte de vitesses'));

        $this->assertSame(['Propriétaire'], $this->destinataires());

        $message = Notification::first()->message;
        $this->assertStringContainsString('Problème technique', $message);
        $this->assertStringContainsString('Boîte de vitesses', $message);
    }

    public function test_un_vehicule_immobilise_previent_le_proprietaire_sans_parler_de_pause(): void
    {
        // Le départ d'un agent n'est pas une pause : le véhicule attend un nouvel agent (2026-11-03).
        $this->fleetNotifications()->vehicleImmobilized($this->pauseVehicule('agent_change'));

        $this->assertSame(['Propriétaire'], $this->destinataires());
        $notification = Notification::first();
        $this->assertSame('Véhicule immobilisé', $notification->title);
        $this->assertStringContainsString('est immobilisé depuis le '.now()->format('d/m/Y').', en attente d\'un nouvel agent', $notification->message);
        $this->assertStringNotContainsString('pause', $notification->message);
    }

    public function test_une_pause_vehicule_ne_previent_ni_les_admins_ni_les_agents(): void
    {
        $this->fleetNotifications()->vehiclePaused($this->pauseVehicule('accident'));

        $this->assertSame(1, Notification::count());
        $this->assertSame($this->proprietaire->id, Notification::first()->user_id);
    }

    public function test_un_autre_proprietaire_n_est_pas_prevenu(): void
    {
        // La portée la plus dangereuse : un propriétaire ne doit rien apprendre du parc
        // d'un autre.
        $autre = User::factory()->profil(Profil::Owner)->create(['name' => 'Autre propriétaire']);

        $this->fleetNotifications()->vehiclePaused($this->pauseVehicule('legal'));

        $this->assertDatabaseMissing('notifications', ['user_id' => $autre->id]);
    }

    public function test_la_reprise_du_vehicule_previent_aussi_le_proprietaire(): void
    {
        $pause = $this->pauseVehicule('technical');
        $pause->update(['end_date' => now()->toDateString()]);

        $this->fleetNotifications()->vehiclePauseEnded($pause->refresh());

        $this->assertSame(['Propriétaire'], $this->destinataires());
    }

    // ----- Paiements ---------------------------------------------------------

    public function test_un_paiement_valide_ne_previent_que_l_agent_paye(): void
    {
        // ⚠️ Surtout PAS les administrateurs : ce n'est pas une action d'agent, et c'est
        // l'un d'eux qui vient de valider.
        $this->financeNotifications()->paymentValidated($this->paiementDe($this->agent));

        $this->assertSame(['Awa Dossou'], $this->destinataires());
    }

    public function test_la_notification_de_paiement_nomme_la_date_du_paiement(): void
    {
        // « Votre paiement a été validé » n'aide pas un agent qui en attend plusieurs :
        // la date est ce qui permet de savoir DUQUEL on parle.
        $paiement = $this->paiementDe($this->agent, '2026-09-12');

        $this->financeNotifications()->paymentValidated($paiement);

        $this->assertStringContainsString('12/09/2026', Notification::first()->message);
    }

    public function test_l_agent_voit_le_montant_brut_jamais_le_net(): void
    {
        // Seuls les administrateurs savent qu'il existe un brut et un net ; l'agent verse
        // le brut, le propriétaire reçoit le net.
        $paiement = $this->paiementDe($this->agent);
        $paiement->update(['payment_type' => 'contract', 'amount' => 6_000, 'net_amount' => 5_871]);

        $this->financeNotifications()->paymentValidated($paiement);
        $this->financeNotifications()->paymentCancelled($paiement);

        foreach (Notification::pluck('message') as $message) {
            $this->assertStringContainsString('6 000', $message);
            $this->assertStringNotContainsString('5 871', $message);
        }
    }

    public function test_un_paiement_annule_previent_aussi_l_agent(): void
    {
        // Un agent qui comptait sur cette somme doit l'apprendre autrement qu'en s'en
        // apercevant.
        $this->financeNotifications()->paymentCancelled($this->paiementDe($this->agent));

        $this->assertSame(['Awa Dossou'], $this->destinataires());
        $this->assertStringContainsString('annulé', Notification::first()->message);
    }

    public function test_un_paiement_sans_destinataire_identifiable_ne_fait_rien_echouer(): void
    {
        // La notification est un effet de bord : elle ne doit JAMAIS empêcher
        // l'enregistrement d'un paiement.
        //
        // ⚠️ `make` et non `create` : `payments.driver_id` est NOT NULL, donc ce cas ne
        // peut pas exister en base aujourd'hui. Le garde protège la situation voisine et
        // bien réelle — un agent dont le compte utilisateur a été supprimé — et rien ne
        // dit que la contrainte tiendra pour toujours.
        $paiement = Payment::factory()->make(['driver_id' => null]);

        $this->financeNotifications()->paymentValidated($paiement);

        $this->assertSame(0, Notification::count());
    }

    // ----- Destinations ------------------------------------------------------

    public function test_les_notifications_d_administrateur_menent_aux_ecrans_livres(): void
    {
        /*
         * ⚠️ Elles n'en portaient aucune tant que l'espace admin du front n'existait pas :
         * une destination vers un écran inexistant est pire qu'aucune destination. Les
         * écrans de réservations ont été livrés le 2026-09-22.
         *
         * ⚠️ N'ajouter une destination qu'une fois l'écran EN LIGNE, pas une fois écrit :
         * le backend se déploie avant le front, et une notification partie entre les deux
         * mènerait à un 404 que personne ne saurait expliquer.
         */
        $course = $this->course();

        $this->bookingNotifications()->bookingAccepted($course, $this->agent);

        $this->assertSame("/admin/bookings/{$course->id}", Notification::first()->data['url']);
    }

    public function test_les_notifications_d_agent_et_de_proprietaire_mènent_a_un_ecran(): void
    {
        $this->workforceNotifications()->leaveApproved($this->demandeDe($this->agent));
        $this->assertSame('/driver/leaves', Notification::latest('id')->first()->data['url']);

        Notification::query()->delete();

        $pause = $this->pauseVehicule('technical');
        $this->fleetNotifications()->vehiclePaused($pause);
        $this->assertStringContainsString(
            "/owner/vehicles/{$pause->vehicle_id}/pauses",
            Notification::latest('id')->first()->data['url'],
        );
    }

    // ----- Fixtures ----------------------------------------------------------

    private function demandeDe(User $user): LeaveRequest
    {
        $driver = Driver::factory()->create(['user_id' => $user->id]);

        return LeaveRequest::factory()->create([
            'driver_id' => $driver->id,
            'start_date' => now()->addDays(3)->toDateString(),
            'requested_days' => 2,
            'status' => 'pending',
        ]);
    }

    private function paiementDe(User $user, ?string $date = null): Payment
    {
        $driver = Driver::factory()->create(['user_id' => $user->id]);

        return Payment::factory()->create([
            'driver_id' => $driver->id,
            'payment_type' => 'commission',
            'payment_date' => $date ?? now()->toDateString(),
        ]);
    }

    private function pauseVehicule(string $motif, ?string $notes = null): VehiclePause
    {
        $vehicule = Vehicle::factory()->create(['owner_id' => $this->proprietaire->id]);
        // `vehicle_pauses.vehicle_contract_id` est NOT NULL : une pause n'existe pas sans
        // contrat de véhicule, la base l'impose.
        $contrat = VehicleContract::factory()->create(['vehicle_id' => $vehicule->id]);

        return VehiclePause::create([
            'id' => (string) Str::uuid(),
            'vehicle_id' => $vehicule->id,
            'vehicle_contract_id' => $contrat->id,
            'start_date' => now()->toDateString(),
            'reason_type' => $motif,
            'reason_notes' => $notes,
            'is_auto' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // ----- Versements au propriétaire (2026-10-22) ---------------------------

    private function versement(string $paidOn = '2026-10-22', ?User $owner = null): OwnerDisbursement
    {
        $vehicle = Vehicle::factory()->create(['owner_id' => $this->proprietaire->id, 'vehicle_number' => '2EV2338 RB']);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['owner_id' => ($owner ?? $this->proprietaire)->id]);

        return OwnerDisbursement::create([
            'vehicle_contract_id' => $contract->id, 'paid_on' => $paidOn, 'amount' => 50_000, 'method' => 'mobile_money', 'status' => 'recorded',
        ]);
    }

    public function test_un_versement_previent_le_proprietaire_du_contrat_et_lui_seul(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-22']);
        $versement = $this->versement();

        $this->financeNotifications()->disbursementRecorded($versement);

        $this->assertSame(['Propriétaire'], $this->destinataires());
        $notification = Notification::first();
        $this->assertSame('Versement de votre revenu', $notification->title);
        $this->assertSame('2EV2338 RB : 50 000 F versés le 22/10/2026.', $notification->message);
        $this->assertNotNull($versement->fresh()->owner_notified_at);
    }

    public function test_un_versement_date_d_avant_la_livraison_ne_previent_personne(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-22']);

        $this->financeNotifications()->disbursementRecorded($this->versement('2026-10-21'));

        $this->assertSame([], $this->destinataires());
    }

    public function test_sans_reglage_aucun_versement_ne_previent(): void
    {
        config(['remuneration.disbursement_notify_from' => null]);

        $this->financeNotifications()->disbursementRecorded($this->versement());

        $this->assertSame([], $this->destinataires());
    }

    public function test_fiches_masquees_aucun_versement_ne_previent(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-22', 'remuneration.owner_visible' => false]);

        $this->financeNotifications()->disbursementRecorded($this->versement());

        $this->assertSame([], $this->destinataires());
    }

    public function test_l_ancien_proprietaire_d_un_vehicule_revendu_n_est_pas_prevenu(): void
    {
        config(['remuneration.disbursement_notify_from' => '2026-10-22']);
        $ancien = User::factory()->profil(Profil::Owner)->create(['name' => 'Ancien']);

        $this->financeNotifications()->disbursementRecorded($this->versement(owner: $ancien));

        $this->assertSame([], $this->destinataires());
    }

    // ----- Date de début provisoire d'un agent (2026-12-09) -----------------

    private function provisionalContract(): \App\Domains\Workforce\Domain\Models\DriverContract
    {
        $vehicle = \App\Domains\Fleet\Domain\Models\Vehicle::factory()->create(['owner_id' => $this->proprietaire->id, 'vehicle_number' => '014']);
        $driver = \App\Domains\Workforce\Domain\Models\Driver::factory()->create(['user_id' => $this->agent->id]);
        $vehicleContract = \App\Domains\Fleet\Domain\Models\VehicleContract::factory()->create(['vehicle_id' => $vehicle->id, 'status' => 'pending', 'start_date' => null]);

        return \App\Domains\Workforce\Domain\Models\DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()
            ->create(['driver_id' => $driver->id, 'start_date' => '2026-12-10']);
    }

    public function test_les_trois_avis_d_arrivee_vont_au_seul_proprietaire_sans_le_nom_de_l_agent(): void
    {
        $contract = $this->provisionalContract();

        $this->fleetNotifications()->agentArrivalPlanned($contract);
        $this->fleetNotifications()->agentArrivalPostponed($contract);
        $this->fleetNotifications()->agentArrivalCancelled($contract->vehicle, $contract->start_date);

        $this->assertSame(['Propriétaire', 'Propriétaire', 'Propriétaire'], $this->destinataires());
        foreach (Notification::all() as $notification) {
            $this->assertStringNotContainsString('Awa', $notification->message);
            $this->assertStringContainsString('10/12/2026', $notification->message);
        }
    }

    public function test_le_rappel_d_un_debut_a_confirmer_va_aux_seuls_administrateurs(): void
    {
        $this->workforceNotifications()->provisionalStartOverdue($this->provisionalContract());

        $this->assertSame(['Admin Deux', 'Admin Un'], $this->destinataires());
        $this->assertStringContainsString('Awa Dossou', Notification::first()->message);
    }
}
