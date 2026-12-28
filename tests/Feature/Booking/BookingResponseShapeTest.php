<?php

namespace Tests\Feature\Booking;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Booking\Domain\Models\PopularPlace;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des routes de Booking ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/booking-responses`,
 * statut compris. Horloge fixée au lundi 7 décembre 2026 à 8 h, appels réseau faussés, et
 * aucune fabrique qui tire un nom au sort : chaque libellé est écrit ici, pour que l'ordre
 * des tests ne change rien. Les tirages de `Str::random` (numéros de réservation,
 * jetons d'inscription) suivent une suite fixe ; uuid, jetons de connexion et dates
 * sont remplacés par un repère.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class BookingResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'booking-responses';

    /**
     * La forme des dates est gardée : `pickup_at` part SANS décalage, et un
     * décalage ajouté doit casser l'instantané. L'horloge est fixée, les chiffres sont masqués.
     */
    protected function keepDateShape(): bool
    {
        return true;
    }

    private string $adminToken;

    private string $driverToken;

    private Driver $driver;

    private Driver $otherDriver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-07 08:00:00');
        // Numéros de réservation et jetons d'inscription tirés par Str::random : une suite
        // fixe à la place du hasard, pour que les libellés qui les citent restent comparables.
        $draw = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$draw): string {
            $draw++;

            return substr(str_repeat(strtoupper(base_convert((string) (1_000_000 + $draw), 10, 36)), 64), 0, $length);
        });
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();
        Storage::fake('local');

        Http::fake([
            'api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]]),
            'photon.komoot.io/*' => Http::response(['type' => 'FeatureCollection', 'features' => [
                PlaceProvidersTest::feature('Akpakpa Dodomè'),
                PlaceProvidersTest::feature('Akpakpa Sègbèya', lat: 6.38, lng: 2.46),
            ]]),
            'nominatim.openstreetmap.org/*' => Http::response([]),
        ]);

        $admin = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $admin->assignRole('admin');
        $this->adminToken = $this->login('awa@chictuktuk.com');

        $this->driver = $this->makeDriver('Koffi Agent', 'koffi@chictuktuk.com', '+22990000002');
        $this->driverToken = $this->login('koffi@chictuktuk.com');
        $this->otherDriver = $this->makeDriver('Sena Agent', 'sena@chictuktuk.com', '+22990000003');

        PopularPlace::create(['name' => 'Dantokpa', 'landmark' => 'Marché, Cotonou', 'aliases' => ['Tokpa'], 'lat' => 6.3700, 'lng' => 2.4300, 'is_active' => true]);
        PopularPlace::create(['name' => 'Étoile Rouge', 'landmark' => 'Carrefour, Cotonou', 'aliases' => [], 'lat' => 6.3650, 'lng' => 2.4100, 'is_active' => true]);
    }

    public function test_admin_lectures(): void
    {
        $simple = $this->createAdminBooking();
        $subscription = $this->createAdminBooking(['client_name' => 'Mme Houngbo', 'days' => 5, 'week_days' => 'lun_ven', 'pickup_time' => '16:00']);

        $this->snapshot(self::DIR, 'admin-index', $this->admin()->getJson('/api/v1/admin/bookings'));
        $this->snapshot(self::DIR, 'admin-index-filtered', $this->admin()->getJson('/api/v1/admin/bookings?filter[status]=pending&sort=-pickup_at'));
        $this->snapshot(self::DIR, 'admin-dashboard', $this->admin()->getJson('/api/v1/admin/dashboard'));

        // L'aller et son retour naissent dans la même seconde, et la liste les départage par
        // leur uuid, tiré au hasard : l'aller-retour ne se crée qu'après la liste.
        $roundTrip = $this->createAdminBooking(['client_name' => 'Bio Aller-Retour', 'round_trip' => true, 'return_time' => '17:00']);
        $this->snapshot(self::DIR, 'admin-show-simple', $this->admin()->getJson("/api/v1/admin/bookings/{$simple}"));
        $this->snapshot(self::DIR, 'admin-show-round-trip', $this->admin()->getJson("/api/v1/admin/bookings/{$roundTrip}"));
        $this->snapshot(self::DIR, 'admin-show-subscription', $this->admin()->getJson("/api/v1/admin/bookings/{$subscription}"));
        $this->snapshot(self::DIR, 'admin-assignable-drivers', $this->admin()->getJson('/api/v1/admin/bookings/assignable-drivers'));
        $this->snapshot(self::DIR, 'admin-quote', $this->admin()->postJson('/api/v1/admin/bookings/quote', [
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35, 'pickup_time' => '14:00',
        ]));
    }

    public function test_admin_ecritures(): void
    {
        $created = $this->admin()->postJson('/api/v1/admin/bookings', $this->bookingPayload());
        $this->snapshot(self::DIR, 'admin-store', $created);
        $id = $created->json('id');

        $this->snapshot(self::DIR, 'admin-update', $this->admin()->putJson("/api/v1/admin/bookings/{$id}", $this->bookingPayload(['client_name' => 'Awa Dossou-Kpè', 'pickup_time' => '15:00', 'base_price' => 2500])));
        $this->snapshot(self::DIR, 'admin-assign-driver', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/assign-driver", ['driver_id' => $this->driver->id]));
        $this->snapshot(self::DIR, 'admin-remove-driver', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/remove-driver"));
        $this->snapshot(self::DIR, 'admin-status', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'cancelled', 'cancellation_reason' => 'Client injoignable']));

        $done = $this->createAdminBooking(['client_name' => 'Course faite']);
        $this->admin()->postJson("/api/v1/admin/bookings/{$done}/assign-driver", ['driver_id' => $this->driver->id])->assertOk();
        $this->admin()->postJson("/api/v1/admin/bookings/{$done}/status", ['status' => 'in_progress'])->assertOk();
        $this->admin()->postJson("/api/v1/admin/bookings/{$done}/status", ['status' => 'completed'])->assertOk();
        $this->snapshot(self::DIR, 'admin-reopen', $this->admin()->postJson("/api/v1/admin/bookings/{$done}/reopen"));

        $subscription = $this->createAdminBooking(['client_name' => 'Mme Houngbo', 'days' => 5, 'week_days' => 'lun_ven']);
        $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/assign-driver", ['driver_id' => $this->driver->id])->assertOk();
        $this->snapshot(self::DIR, 'admin-transfer-subscription', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/transfer-subscription", ['driver_id' => $this->otherDriver->id]));
        $this->snapshot(self::DIR, 'refus-admin-terminate-not-running', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/terminate-subscription"));
        // Le premier jour fait : l'abonnement court, il se résilie.
        $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/status", ['status' => 'in_progress'])->assertOk();
        $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/status", ['status' => 'completed'])->assertOk();
        $this->snapshot(self::DIR, 'admin-terminate-subscription', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/terminate-subscription", ['cancellation_reason' => 'Fin demandée par le client']));
        // Le renouvellement d'un abonnement achevé (2026-12-18), juste après sa résiliation.
        $this->snapshot(self::DIR, 'admin-renew', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/renew", $this->bookingPayload(['client_name' => 'Mme Houngbo', 'days' => 5, 'week_days' => 'lun_ven'])));
        $this->snapshot(self::DIR, 'refus-admin-renew-renewed', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/renew", $this->bookingPayload(['client_name' => 'Mme Houngbo', 'days' => 5, 'week_days' => 'lun_ven'])));

        $alive = $this->createAdminBooking(['client_name' => 'Encore vivante']);
        $this->snapshot(self::DIR, 'refus-admin-destroy-alive', $this->admin()->deleteJson("/api/v1/admin/bookings/{$alive}"));
        $this->admin()->deleteJson("/api/v1/admin/bookings/{$id}")->assertNoContent(); // la course annulée plus haut
    }

    /** L'attente du client et le devis (2026-12-28). */
    public function test_admin_devis(): void
    {
        $store = $this->admin()->postJson('/api/v1/admin/bookings', $this->bookingPayload(['client_name' => 'Mme Devis', 'awaiting_client' => true]));
        $this->snapshot(self::DIR, 'admin-store-awaiting-client', $store);
        $id = $store->json('id');

        $this->snapshot(self::DIR, 'refus-admin-quote-not-generated', $this->admin()->getJson("/api/v1/admin/bookings/{$id}/quote-document"));
        $this->snapshot(self::DIR, 'admin-quote-document', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/quote-document"));
        $this->snapshot(self::DIR, 'admin-client-accepted', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted"));
        $this->snapshot(self::DIR, 'refus-admin-client-accepted', $this->admin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted"));
    }

    public function test_admin_inscription(): void
    {
        $subscription = $this->createAdminBooking(['client_name' => 'Mme Houngbo', 'days' => 5, 'week_days' => 'lun_ven']);
        $enrollment = SubscriptionEnrollment::where('booking_id', $subscription)->firstOrFail();

        $this->snapshot(self::DIR, 'admin-enrollment-link', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/enrollment/link"));
        $this->snapshot(self::DIR, 'admin-enrollment-not-submitted', $this->admin()->putJson("/api/v1/admin/bookings/{$subscription}/enrollment", $this->enrollmentAnswers()));

        $this->post("/api/v1/public/enrollments/{$enrollment->token}", $this->enrollmentAnswers(['id_document_type' => 'cni', 'id_document' => $this->pdf()]), ['Accept' => 'application/json'])
            ->assertCreated();

        $this->snapshot(self::DIR, 'admin-enrollment-update', $this->admin()->putJson("/api/v1/admin/bookings/{$subscription}/enrollment", $this->enrollmentAnswers(['school_name' => 'CEG Gbégamey'])));
        $this->snapshot(self::DIR, 'refus-admin-enrollment-link-submitted', $this->admin()->postJson("/api/v1/admin/bookings/{$subscription}/enrollment/link"));

        $file = $this->admin()->get("/api/v1/admin/bookings/{$subscription}/enrollment/id-document");
        $file->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_admin_reglages(): void
    {
        $this->snapshot(self::DIR, 'admin-pricing-show', $this->admin()->getJson('/api/v1/admin/settings/pricing'));
        $this->snapshot(self::DIR, 'admin-pricing-update', $this->admin()->putJson('/api/v1/admin/settings/pricing', [
            'base_price' => 1200, 'price_per_km' => 200, 'time_surcharge' => 500,
            'surcharge_free_start_hour' => 7, 'surcharge_free_end_hour' => 19,
        ]));

        $this->snapshot(self::DIR, 'admin-places-index', $this->admin()->getJson('/api/v1/admin/settings/popular-places'));
        $added = $this->admin()->postJson('/api/v1/admin/settings/popular-places', [
            'name' => 'Complexe scolaire Les Cracks', 'landmark' => 'Fidjrossè, Cotonou', 'aliases' => ['CS Les Cracks'],
            'lat' => 6.3561, 'lng' => 2.3728, 'is_active' => true,
        ]);
        $this->snapshot(self::DIR, 'admin-places-store', $added);
        $id = PopularPlace::where('name', 'Complexe scolaire Les Cracks')->value('id');
        $this->snapshot(self::DIR, 'admin-places-update', $this->admin()->putJson("/api/v1/admin/settings/popular-places/{$id}", [
            'name' => 'Les Cracks', 'landmark' => null, 'aliases' => [], 'lat' => 6.3561, 'lng' => 2.3728, 'is_active' => false,
        ]));
        $this->snapshot(self::DIR, 'admin-places-destroy', $this->admin()->deleteJson("/api/v1/admin/settings/popular-places/{$id}"));
    }

    public function test_agent(): void
    {
        $free = $this->createAdminBooking(['client_name' => 'Course libre']);
        $this->createAdminBooking(['client_name' => 'Abonné', 'days' => 5, 'week_days' => 'lun_ven', 'pickup_time' => '16:00']);

        $this->snapshot(self::DIR, 'driver-available', $this->driverApi()->getJson('/api/v1/driver/bookings/available'));
        $this->snapshot(self::DIR, 'driver-accept', $this->driverApi()->postJson("/api/v1/driver/bookings/{$free}/accept"));
        $this->snapshot(self::DIR, 'driver-assigned', $this->driverApi()->getJson('/api/v1/driver/bookings/assigned'));
        $this->snapshot(self::DIR, 'driver-start', $this->driverApi()->postJson("/api/v1/driver/bookings/{$free}/start"));
        $this->travel(30)->minutes();
        $this->snapshot(self::DIR, 'driver-complete', $this->driverApi()->postJson("/api/v1/driver/bookings/{$free}/complete"));
        $this->snapshot(self::DIR, 'driver-history', $this->driverApi()->getJson('/api/v1/driver/bookings/history'));
        $this->snapshot(self::DIR, 'driver-history-search', $this->driverApi()->getJson('/api/v1/driver/bookings/history?search=libre'));
        $this->snapshot(self::DIR, 'driver-dashboard', $this->driverApi()->getJson('/api/v1/driver/dashboard'));

        $toCancel = $this->createAdminBooking(['client_name' => 'Course annulée']);
        $this->driverApi()->postJson("/api/v1/driver/bookings/{$toCancel}/accept")->assertOk();
        $this->snapshot(self::DIR, 'driver-cancel', $this->driverApi()->postJson("/api/v1/driver/bookings/{$toCancel}/cancel", ['cancellation_reason' => 'Client injoignable au départ']));

        $parent = Booking::where('client_name', 'Abonné')->whereNull('parent_booking_id')->where('status', 'pending')->firstOrFail();
        $this->driverApi()->postJson("/api/v1/driver/bookings/{$parent->id}/accept")->assertOk();
        $child = Booking::create([
            'booking_number' => 'CTT-ENFANT01', 'status' => 'pending', 'base_price' => $parent->base_price, 'total_price' => $parent->total_price,
            'pickup_date' => '2026-12-08', 'pickup_time' => '14:00:00', 'from_location' => $parent->from_location, 'to_location' => $parent->to_location,
            'distance' => $parent->distance, 'phone' => $parent->phone, 'client_name' => 'Abonné', 'days' => $parent->days, 'remaining_days' => 0,
            'week_days' => $parent->week_days, 'round_trip' => false, 'trip_type' => 'go', 'is_recurring' => false,
            'parent_booking_id' => $parent->id, 'subscription_driver_id' => $this->driver->id, 'user_id' => $parent->user_id,
        ]);
        $this->snapshot(self::DIR, 'driver-revoke-subscription', $this->driverApi()->postJson("/api/v1/driver/bookings/{$child->id}/revoke-subscription"));
    }

    public function test_public(): void
    {
        $this->snapshot(self::DIR, 'public-quote', $this->getJson('/api/v1/public/pricing/quote?from_lat=6.36&from_lng=2.38&to_lat=6.37&to_lng=2.35&pickup_time=14:00'));
        $this->snapshot(self::DIR, 'public-places', $this->getJson('/api/v1/public/places?q=akpakpa'));
        $this->snapshot(self::DIR, 'public-places-short', $this->getJson('/api/v1/public/places?q=a'));

        $this->snapshot(self::DIR, 'public-booking-store', $this->postJson('/api/v1/public/bookings', $this->publicPayload()));
        $subscription = $this->postJson('/api/v1/public/bookings', $this->publicPayload(['days' => 5, 'week_days' => 'lun_ven']));
        $this->snapshot(self::DIR, 'public-booking-store-subscription', $subscription);

        $token = SubscriptionEnrollment::query()->latest('created_at')->value('token');
        $this->snapshot(self::DIR, 'public-enrollment-show', $this->getJson("/api/v1/public/enrollments/{$token}"));
        $this->snapshot(self::DIR, 'public-enrollment-submit', $this->post("/api/v1/public/enrollments/{$token}", $this->enrollmentAnswers(), ['Accept' => 'application/json']));
    }

    public function test_refus(): void
    {
        $taken = $this->createAdminBooking(['client_name' => 'Déjà prise']);
        $this->admin()->postJson("/api/v1/admin/bookings/{$taken}/assign-driver", ['driver_id' => $this->otherDriver->id])->assertOk();
        $this->snapshot(self::DIR, 'refus-driver-accept-taken', $this->driverApi()->postJson("/api/v1/driver/bookings/{$taken}/accept"));
        $this->snapshot(self::DIR, 'refus-driver-cancel-no-reason', $this->driverApi()->postJson("/api/v1/driver/bookings/{$taken}/cancel", []));

        $this->snapshot(self::DIR, 'refus-admin-status-invalid', $this->admin()->postJson("/api/v1/admin/bookings/{$taken}/status", ['status' => 'expired']));
        $this->snapshot(self::DIR, 'refus-admin-transfer-not-subscription', $this->admin()->postJson("/api/v1/admin/bookings/{$taken}/transfer-subscription", ['driver_id' => $this->driver->id]));
        $this->snapshot(self::DIR, 'refus-admin-store-invalid', $this->admin()->postJson('/api/v1/admin/bookings', ['phone' => '']));
        $this->snapshot(self::DIR, 'refus-admin-places-duplicate', $this->admin()->postJson('/api/v1/admin/settings/popular-places', [
            'name' => 'dantokpa', 'landmark' => null, 'aliases' => [], 'lat' => 6.37, 'lng' => 2.43, 'is_active' => true,
        ]));

        $expired = SubscriptionEnrollment::factory()->expired()->create();
        $this->snapshot(self::DIR, 'refus-public-enrollment-expired', $this->getJson("/api/v1/public/enrollments/{$expired->token}"));
        $this->snapshot(self::DIR, 'refus-public-enrollment-malformed', $this->getJson('/api/v1/public/enrollments/court'));
        $this->snapshot(self::DIR, 'refus-public-booking-invalid', $this->postJson('/api/v1/public/bookings', $this->publicPayload(['terms_accepted' => false])));
        $this->snapshot(self::DIR, 'refus-public-places-too-long', $this->getJson('/api/v1/public/places?q='.str_repeat('a', 101)));
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        parent::tearDown();
    }

    private function account(Profil $profil, string $name, string $email, string $phone): User
    {
        return User::factory()->profil($profil)->create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'adresse' => 'Cotonou',
            'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
    }

    private function makeDriver(string $name, string $email, string $phone): Driver
    {
        $user = $this->account(Profil::Driver, $name, $email, $phone);
        $user->assignRole('driver');

        return Driver::factory()->create(['user_id' => $user->id, 'is_available' => true]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
    }

    /** Voir NotificationsApiTest : le garde mémorise l'utilisateur entre deux requêtes. */
    private function admin(): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$this->adminToken);
    }

    private function driverApi(): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$this->driverToken);
    }

    private function bookingPayload(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Awa Dossou', 'phone' => '+22997000000',
            'from_location' => 'Cadjehoun', 'to_location' => 'Fidjrossè',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => '2026-12-07', 'pickup_time' => '14:00', 'base_price' => 2000,
            'special_requests' => 'Deux sacs',
        ], $extra);
    }

    private function createAdminBooking(array $extra = []): string
    {
        $this->travel(1)->seconds(); // un ordre de création sans égalité

        return $this->admin()->postJson('/api/v1/admin/bookings', $this->bookingPayload($extra))->assertCreated()->json('id');
    }

    private function publicPayload(array $extra = []): array
    {
        return array_merge([
            'from_location' => 'Cadjehoun', 'to_location' => 'Fidjrossè',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => '2026-12-08', 'pickup_time' => '14:00', 'phone' => '+22997000009',
            'terms_accepted' => true,
        ], $extra);
    }

    private function enrollmentAnswers(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Awa Dossou', 'whatsapp' => '+22997000000', 'email' => null,
            'home_address' => 'Cadjehoun, rue 12', 'kind' => 'school',
            'school_name' => 'Collège Père Aupiais', 'school_contact' => null,
            'workplace' => null, 'work_hours' => null,
            'pickup_landmark' => 'Pharmacie Camp Guézo', 'dropoff_landmark' => 'Entrée principale',
            'people' => [['full_name' => 'Kemi Dossou', 'age' => 9, 'school_class' => 'CM1', 'health_notes' => 'RAS', 'profession' => null]],
            'commitments' => array_fill_keys(['payment', 'notify_changes', 'cooperate', 'planned_service', 'absences_impact', 'monthly_due'], true),
            'id_document_type' => null, 'id_document_other' => null,
        ], $extra);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cni.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }
}
