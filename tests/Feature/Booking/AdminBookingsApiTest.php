<?php

namespace Tests\Feature\Booking;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Le CONTRAT des réservations de l'administration : qui entre, qui est refusé, et ce que
 * le JSON contient.
 *
 * `AdminBookingWritesTest` couvre le comportement des écritures ; ce fichier-ci couvre
 * les gardes et la forme des réponses.
 */
class AdminBookingsApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: string} */
    private function login(Profil $profil, array $permissions): array
    {
        $user = User::factory()->profil($profil)->create(['password' => Hash::make('bon-mot-de-passe')]);

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');

        return [$user, $token];
    }

    /** Voir NotificationsApiTest : le garde mémorise l'utilisateur entre deux requêtes. */
    private function header(string $token): self
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    // ----- Les gardes --------------------------------------------------------

    public function test_view_bookings_ouvre_la_liste(): void
    {
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings')->assertOk();
    }

    public function test_sans_view_bookings_la_liste_est_refusee(): void
    {
        [, $token] = $this->login(Profil::Admin, ['view-dashboard']);

        $this->header($token)->getJson('/api/v1/admin/bookings')->assertForbidden();
    }

    public function test_un_agent_ne_peut_pas_ouvrir_les_reservations_de_l_administration(): void
    {
        // ⚠️ Même avec `view-bookings`, que le rôle `driver` porte : `abilities:admin`
        // écarte un jeton émis pour un compte agent.
        [, $token] = $this->login(Profil::Driver, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings')->assertForbidden();
    }

    public function test_les_ecritures_exigent_edit_bookings(): void
    {
        // ⚠️ Les routes Blade correspondantes ne portent que `profil:admin` : l'API est
        // plus stricte, comme sur les pauses. Le profil recouvre `admin` et
        // `utilisateur`, et c'est la permission qui les distingue.
        $booking = Booking::factory()->create(['status' => 'pending', 'driver_id' => null]);
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)
            ->postJson("/api/v1/admin/bookings/{$booking->id}/status", ['status' => 'confirmed'])
            ->assertForbidden();
    }

    public function test_la_suppression_exige_sa_propre_permission(): void
    {
        $booking = Booking::factory()->create();
        [, $token] = $this->login(Profil::Admin, ['view-bookings', 'edit-bookings']);

        $this->header($token)->deleteJson("/api/v1/admin/bookings/{$booking->id}")->assertForbidden();
    }

    // ----- Le contrat --------------------------------------------------------

    public function test_la_liste_tranche_la_nature_de_chaque_course(): void
    {
        /*
         * ⚠️ Le point de ce champ. La vue Blade enchaîne quatre tests d'accesseurs qui se
         * recoupent, et c'est leur ORDRE qui les départage. Le front n'a pas à reproduire
         * cet ordre : le serveur répond `kind`.
         */
        $parent = Booking::factory()->create(['is_recurring' => true, 'parent_booking_id' => null]);
        Booking::factory()->create(['parent_booking_id' => $parent->id, 'is_recurring' => false]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $kinds = collect($this->header($token)->getJson('/api/v1/admin/bookings')->assertOk()->json('data'))
            ->pluck('kind')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['subscription_child', 'subscription_parent'], $kinds);
    }

    public function test_chaque_ligne_annonce_les_actions_qu_elle_propose(): void
    {
        /*
         * ⚠️ Le tableau Blade porte « Assigner » et « Retirer » EN LIGNE, à côté du lien
         * vers le dossier : c'est là qu'on affecte au quotidien. Les conditions sont les
         * mêmes que sur le dossier, et elles viennent du serveur — les recalculer par
         * ligne en ferait une troisième version de la règle.
         */
        Booking::factory()->create(['status' => 'pending', 'driver_id' => null]);
        Booking::factory()->create(['status' => 'expired', 'driver_id' => null]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $lignes = collect($this->header($token)->getJson('/api/v1/admin/bookings')->json('data'))
            ->keyBy('status');

        $this->assertTrue($lignes['pending']['can_assign_driver']);
        // Une course expirée a raté son heure de départ : plus personne à y affecter.
        $this->assertFalse($lignes['expired']['can_assign_driver']);
        $this->assertFalse($lignes['pending']['can_remove_driver']);
    }

    public function test_le_filtre_de_statut_et_la_recherche(): void
    {
        // ⚠️ `booking_number` est ENGENDRÉ par le modèle et écrase toute valeur fournie :
        // la recherche se teste sur une colonne que l'on maîtrise.
        Booking::factory()->create(['status' => 'pending', 'from_location' => 'Cotonou, Ganhi']);
        Booking::factory()->create(['status' => 'completed', 'from_location' => 'Parakou, Centre']);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings?filter[status]=pending')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.from_location', 'Cotonou, Ganhi');

        $this->header($token)->getJson('/api/v1/admin/bookings?filter[search]=Parakou')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.from_location', 'Parakou, Centre');
    }

    public function test_le_dossier_distingue_les_montants_reels_de_l_estimation(): void
    {
        /*
         * ⚠️ En base, `commission` et `driver_earning` sont NOT NULL et valent 0 par
         * défaut : une course non terminée y porte un zéro qui ressemble à un montant
         * réglé. L'API les rend `null` tant que la course n'est pas terminée, pour que
         * « 0 FCFA » ne puisse pas se lire comme « rien ne sera versé ».
         */
        $booking = Booking::factory()->create([
            'status' => 'pending',
            'base_price' => 3000,
        ]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('commission', null)
            ->assertJsonPath('driver_earning', null)
            // 15 % de 3000, arrondi au multiple de 50 supérieur. `assertJsonPath`
            // compare STRICTEMENT, et JSON rend 450.0 comme l'entier 450.
            ->assertJsonPath('commission_preview', 450)
            ->assertJsonPath('can_be_cancelled', true);
    }

    public function test_le_dossier_porte_les_coordonnees_du_trajet(): void
    {
        /*
         * ⚠️ Sans elles, le formulaire d'ÉDITION ne peut pas présélectionner le trajet
         * dans l'autocomplétion : tout enregistrement qui ne touche pas au lieu
         * enverrait des coordonnées à zéro et effacerait le trajet existant.
         */
        $booking = Booking::factory()->create([
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
        ]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('from_lat', 6.36)
            ->assertJsonPath('from_lng', 2.38)
            ->assertJsonPath('to_lat', 6.37)
            ->assertJsonPath('to_lng', 2.35);
    }

    public function test_une_reservation_introuvable_donne_404(): void
    {
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)
            ->getJson('/api/v1/admin/bookings/01930000-0000-7000-8000-000000000000')
            ->assertNotFound();
    }

    public function test_les_agents_affectables_ne_sont_pas_pris_pour_une_reservation(): void
    {
        /*
         * ⚠️ `bookings/assignable-drivers` est déclarée AVANT `bookings/{booking}` :
         * Laravel confronte les routes dans l'ordre, et le chemin satisferait le
         * paramètre `{booking}` si celui-ci venait en premier. On chercherait alors une
         * réservation dont l'identifiant est « assignable-drivers », et l'écran recevrait
         * un 404 sans cause visible.
         */
        $user = User::factory()->profil(Profil::Driver)->create(['name' => 'Awa Dossou']);
        Driver::factory()->create(['user_id' => $user->id, 'is_available' => true]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings/assignable-drivers')
            ->assertOk()
            ->assertJsonPath('0.name', 'Awa Dossou');
    }

    public function test_une_liste_vide_est_une_page_vide_et_non_une_erreur(): void
    {
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('total', 0)
            ->assertJsonPath('last_page', 1);
    }

    public function test_la_liste_est_paginee(): void
    {
        /*
         * ⚠️ Les réservations s'accumulent sans fin, contrairement aux agents : tout
         * renvoyer aurait fini par charger des milliers de lignes dans un seul appel.
         */
        Booking::factory()->count(30)->create();

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('total', 30)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('current_page', 1);

        $this->header($token)->getJson('/api/v1/admin/bookings?page=2')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('current_page', 2);
    }

    public function test_la_pagination_ne_laisse_pas_tout_charger(): void
    {
        // Sans plafond, `per_page=100000` rendrait la pagination décorative.
        Booking::factory()->count(30)->create();

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings?per_page=100000')
            ->assertOk()
            ->assertJsonPath('per_page', 100);
    }

    /** La convention commune des listes depuis le 2026-09-28 : `sort=created_at` ou `-created_at`. */
    public function test_the_list_sorts_by_creation_date_either_way(): void
    {
        $old = Booking::factory()->create(['created_at' => now()->subDays(2)]);
        $recent = Booking::factory()->create(['created_at' => now()->subDay()]);
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings')->assertJsonPath('data.0.id', $recent->id);
        $this->header($token)->getJson('/api/v1/admin/bookings?sort=created_at')->assertJsonPath('data.0.id', $old->id);
        $this->header($token)->getJson('/api/v1/admin/bookings?sort=phone')
            ->assertStatus(400)
            ->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    /**
     * Les colonnes du tableau se trient sur TOUTE la liste depuis le 2026-09-28 — avant,
     * le navigateur ne rangeait que les 25 courses affichées. « Client » et « Agent » sont
     * calculés : le nom saisi ou celui du compte, et le nom du compte de l'agent.
     */
    public function test_the_table_columns_sort_the_whole_list(): void
    {
        $zoe = User::factory()->create(['name' => 'Zoé Client']);
        $b1 = Booking::factory()->create(['client_name' => null, 'user_id' => $zoe->id,
            'base_price' => 3000, 'pickup_date' => '2026-10-02', 'pickup_time' => '08:00:00',
            'driver_id' => Driver::factory()->create(['user_id' => User::factory()->create(['name' => 'Bio Agent'])->id])->id]);
        $b2 = Booking::factory()->create(['client_name' => 'Adjoa',
            'base_price' => 5000, 'pickup_date' => '2026-10-01', 'pickup_time' => '09:00:00',
            'driver_id' => Driver::factory()->create(['user_id' => User::factory()->create(['name' => 'Ali Agent'])->id])->id]);
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $first = fn (string $sort) => $this->header($token)->getJson("/api/v1/admin/bookings?sort={$sort}")->assertOk()->json('data.0.id');

        // Le numéro est tiré au hasard à la création (`Booking::booted`) : on attend le plus petit.
        $lowest = strcmp($b1->booking_number, $b2->booking_number) < 0 ? $b1 : $b2;
        $this->assertSame($lowest->id, $first('booking_number'));
        $this->assertSame($b2->id, $first('-base_price'));
        $this->assertSame($b2->id, $first('pickup_at'));
        $this->assertSame($b2->id, $first('client_name'), 'le nom saisi, « Adjoa », avant le compte « Zoé »');
        $this->assertSame($b1->id, $first('-client_name'));
        $this->assertSame($b2->id, $first('driver_name'));
    }

    public function test_l_ordre_est_departage_quand_les_dates_sont_identiques(): void
    {
        /*
         * ⚠️ `created_at` n'est PAS unique — le cron crée toutes les courses filles d'un
         * abonnement dans la même seconde. Sans second critère de tri, PostgreSQL rend
         * ces lignes dans l'ordre qui l'arrange, et rien ne garantit qu'il soit le même
         * d'une requête à l'autre : une course peut alors paraître sur deux pages, ou sur
         * aucune.
         *
         * ⚠️ Le test ne peut PAS reproduire l'instabilité — sur une table fraîche,
         * PostgreSQL rend l'ordre physique, qui se trouve être stable. Il vérifie donc
         * que le départage EST APPLIQUÉ, en exigeant l'ordre croissant des `id` : c'est
         * la seule chose observable, et elle tombe dès que le second `orderBy` disparaît.
         * Croissant depuis le 2026-09-28 (socle `ListQuery`, commun à toutes les listes) :
         * des uuid n'ont pas d'ordre chronologique, le sens du départage est indifférent.
         */
        $instant = now()->subDay();
        Booking::factory()->count(6)->create(['created_at' => $instant, 'updated_at' => $instant]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $ids = collect($this->header($token)->getJson('/api/v1/admin/bookings')->json('data'))
            ->pluck('id')
            ->all();

        $attendu = $ids;
        sort($attendu);

        $this->assertSame($attendu, $ids, 'les dates identiques ne sont pas départagées par l\'identifiant');
    }

    public function test_le_dossier_annonce_ce_qu_il_autorise(): void
    {
        /*
         * ⚠️ Les règles d'action du Blade vivaient en conditions de GABARIT — `$canAssign`,
         * `$canRemoveDriver`, `$canDelete` en tête de `show.blade.php` — donc invisibles
         * de l'API et contournables par un appel direct. Le serveur les applique ET les
         * annonce : le front affiche ce qu'on lui dit, il ne recalcule rien.
         */
        $booking = Booking::factory()->create(['status' => 'pending', 'driver_id' => null]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('allowed_statuses', ['confirmed', 'cancelled'])
            ->assertJsonPath('can_assign_driver', true)
            ->assertJsonPath('can_remove_driver', false)
            // Une course vivante ne se supprime pas : elle s'annule.
            ->assertJsonPath('can_delete', false);
    }

    public function test_une_course_close_n_autorise_plus_rien_sauf_rouvrir(): void
    {
        /*
         * ⚠️ « Rouvrir » est la SEULE issue d'une course terminée, et elle ne passe pas
         * par le menu des statuts : elle défait la commission, le gain de l'agent et son
         * compteur de trajets, là où un changement de statut ne défait rien.
         */
        $booking = Booking::factory()->create(['status' => 'completed']);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('allowed_statuses', [])
            ->assertJsonPath('can_assign_driver', false)
            ->assertJsonPath('can_remove_driver', false)
            ->assertJsonPath('can_delete', false)
            ->assertJsonPath('can_reopen', true);
    }

    /**
     * « Non traitée » (`missed`) : une course enfant d'abonnement que personne n'a prise,
     * rattrapée en fin d'abonnement. Close comme une course expirée — et ni supprimable
     * ni réouvrable : c'est la trace du trajet dû au client.
     */
    public function test_une_course_non_traitee_est_close_et_se_lit_sans_erreur(): void
    {
        $booking = Booking::factory()->create(['status' => 'missed', 'driver_id' => null]);

        [, $token] = $this->login(Profil::Admin, ['view-bookings', 'delete-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('allowed_statuses', [])
            ->assertJsonPath('can_assign_driver', false)
            ->assertJsonPath('can_delete', false)
            ->assertJsonPath('can_reopen', false);

        $this->header($token)->getJson('/api/v1/admin/bookings?filter[status]=missed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $booking->id);
    }

    public function test_une_course_annulee_ne_se_rouvre_pas(): void
    {
        // Rouvrir ne défait qu'une CLÔTURE. Une course annulée a suivi un autre chemin,
        // et n'a produit ni commission ni gain à retirer.
        $booking = Booking::factory()->create(['status' => 'cancelled']);

        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()->assertJsonPath('can_reopen', false);
    }

    public function test_rouvrir_exige_edit_bookings(): void
    {
        $booking = Booking::factory()->create(['status' => 'completed']);
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->postJson("/api/v1/admin/bookings/{$booking->id}/reopen")
            ->assertForbidden();
    }

    public function test_une_course_annulee_est_la_seule_a_se_supprimer(): void
    {
        $booking = Booking::factory()->create(['status' => 'cancelled']);

        [, $token] = $this->login(Profil::Admin, ['view-bookings', 'delete-bookings']);

        $this->header($token)->getJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertOk()->assertJsonPath('can_delete', true);

        $this->header($token)->deleteJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertNoContent();
    }

    public function test_une_course_vivante_ne_se_supprime_pas_par_appel_direct(): void
    {
        // ⚠️ Le contrôleur Blade supprimait SANS condition ; seule sa vue décidait
        // d'afficher le bouton. La règle n'existait donc que dans le gabarit.
        $booking = Booking::factory()->create(['status' => 'pending']);

        [, $token] = $this->login(Profil::Admin, ['view-bookings', 'delete-bookings']);

        $this->header($token)->deleteJson("/api/v1/admin/bookings/{$booking->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'BOOKING_NOT_DELETABLE');
    }

    // ----- Les filtres du type et de l'agent (2026-10-05) ---------------------

    /** Les identifiants des courses que rend la liste, triés. */
    private function ids(string $token, string $query): array
    {
        return collect($this->header($token)->getJson('/api/v1/admin/bookings?'.$query)->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();
    }

    /** @param  Booking[]  $bookings */
    private function sorted(Booking ...$bookings): array
    {
        return collect($bookings)->pluck('id')->sort()->values()->all();
    }

    public function test_le_type_separe_les_abonnements_des_courses_uniques(): void
    {
        $parent = Booking::factory()->subscriptionParent()->create();
        $day = Booking::factory()->subscriptionChild($parent)->create();
        $single = Booking::factory()->roundTrip()->create();
        $return = Booking::factory()->returnOf($single)->create();
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->assertSame($this->sorted($parent, $day), $this->ids($token, 'filter[kind]=subscription'));
        // Le retour d'une course simple est une course unique, comme la colonne « Type ».
        $this->assertSame($this->sorted($single, $return), $this->ids($token, 'filter[kind]=single'));
        $this->assertCount(4, $this->ids($token, 'filter[kind]='));
    }

    public function test_un_type_inconnu_est_refuse(): void
    {
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->header($token)->getJson('/api/v1/admin/bookings?filter[kind]=navette')
            ->assertStatus(400)->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    public function test_l_agent_filtre_les_courses_qu_il_a_prises(): void
    {
        $awa = Driver::factory()->create();
        $koffi = Driver::factory()->create();
        $first = Booking::factory()->confirmed($awa)->create();
        $second = Booking::factory()->completed($awa)->create();
        $other = Booking::factory()->confirmed($koffi)->create();
        // Une journée d'abonnement réservée à Awa mais pas encore acceptée : pas la sienne.
        $parent = Booking::factory()->subscriptionParent()->create();
        Booking::factory()->subscriptionChild($parent)->linkedToSubscriptionDriver($awa)->create();
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $this->assertSame($this->sorted($first, $second), $this->ids($token, "filter[driver_id]={$awa->id}"));
        $this->assertSame($this->sorted($other), $this->ids($token, "filter[driver_id]={$koffi->id}&filter[kind]=single"));
    }

    public function test_les_agents_du_filtre_viennent_avec_la_page(): void
    {
        Driver::factory()->for(User::factory()->profil(Profil::Driver)->state(['name' => 'Zoé Agbo']))->create();
        Driver::factory()->for(User::factory()->profil(Profil::Driver)->state(['name' => 'Awa Dossou']))->create();
        [, $token] = $this->login(Profil::Admin, ['view-bookings']);

        $drivers = $this->header($token)->getJson('/api/v1/admin/bookings')->assertOk()->json('drivers');

        $this->assertSame(['Awa Dossou', 'Zoé Agbo'], array_column($drivers, 'name'));
        $this->assertSame(['id', 'name'], array_keys($drivers[0]));
    }
}
