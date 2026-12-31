<?php

namespace Tests\Feature\Api;

use App\Domains\Booking\Application\Data\CalculatePriceData;
use App\Domains\Identity\Application\Data\AdminRoleFormData;
use App\Domains\Identity\Application\Data\UserData;
use App\Domains\Identity\Domain\Models\User;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\LaravelData\Support\Validation\ValidationContext;
use Spatie\LaravelData\Support\Validation\ValidationPath;
use Tests\TestCase;

/**
 * La doc ne ment pas (2026-12) : le schéma documenté porte les clés que l'API sert
 * vraiment — snake_case compris. C'est aussi le critère qui a choisi l'extension
 * laravel-data de Scramble.
 */
class ApiDocsSchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Les chemins de Booking ; les routes publiques, une par une, pour ne pas compter celles d'un autre domaine. */
    private const BOOKING_PREFIXES = [
        '/admin/bookings', '/admin/dashboard', '/admin/settings/pricing', '/admin/settings/popular-places',
        '/driver/bookings', '/driver/dashboard',
        '/public/pricing', '/public/places', '/public/bookings', '/public/enrollments',
    ];

    /** Les chemins de Finance. */
    private const FINANCE_PREFIXES = [
        '/admin/payments', '/admin/commissions', '/admin/remuneration-statements', '/admin/disbursements',
        '/admin/vehicle-contracts/{contractId}/disbursements', '/admin/driver-contracts/{id}/payments',
        '/admin/dashboard/finance', '/driver/finance', '/owner/statements', '/owner/vehicles/{id}/statements', '/owner/vehicles/{id}/disbursements',
        '/owner/disbursements', '/owner/earnings',
    ];

    /** Les chemins de Fleet ; les routes de Finance qui s'y logent sont écartées par `fleetOperations()`. */
    private const FLEET_PREFIXES = [
        '/admin/dashboard/vehicles', '/admin/filter-options/owners', '/admin/owners', '/admin/vehicles', '/admin/vehicle-contracts', '/admin/internal-assignments',
        '/admin/settings/vehicle-contracts', '/admin/settings/preparation-steps', '/owner/vehicles',
    ];

    /** Les chemins de Workforce ; la génération des paiements d'un contrat agent, à Finance, est écartée par `workforceOperations()`. */
    private const WORKFORCE_PREFIXES = [
        '/admin/dashboard/drivers', '/admin/filter-options/drivers', '/admin/drivers', '/admin/driver-contracts', '/admin/leaves', '/admin/leave-requests', '/driver/leaves',
    ];

    /** Les chemins des communiqués : l'administration et les communiqués reçus. */
    private const ANNOUNCEMENT_PREFIXES = ['/admin/announcements', '/announcements'];

    private const CONTENT_PREFIXES = ['/admin/glossary', '/owner/glossary'];

    /** Les six routes de Notification qui répondent 204. */
    private const NOTIFICATION_NO_CONTENT = [
        ['patch', '/notifications/{id}/read'], ['patch', '/notifications/{id}/unread'], ['delete', '/notifications/{id}'],
        ['patch', '/notifications/read-all'], ['post', '/notifications/devices'], ['delete', '/notifications/devices'],
    ];

    public function test_le_schema_documente_de_auth_me_a_les_cles_reellement_servies(): void
    {
        config(['api-docs.domains' => ['Identity']]);
        $doc = $this->openApiDocument();

        $schema = $this->resolve($doc, $doc['paths']['/auth/me']['get']['responses']['200']['content']['application/json']['schema']);
        $user = User::factory()->create(['profil' => 'admin']);

        $this->assertEqualsCanonicalizing(
            array_keys(UserData::fromModel($user)->toArray()),
            array_keys($schema['properties'] ?? []),
        );
    }

    public function test_le_corps_documente_de_la_creation_d_un_role_suit_ses_regles(): void
    {
        config(['api-docs.domains' => ['Identity']]);
        $doc = $this->openApiDocument();

        $schema = $this->resolve($doc, $doc['paths']['/admin/roles']['post']['requestBody']['content']['application/json']['schema']);
        $expected = array_values(array_filter(array_keys(AdminRoleFormData::rules()), fn (string $key) => ! str_contains($key, '.')));

        $this->assertEqualsCanonicalizing($expected, array_keys($schema['properties'] ?? []));
    }

    public function test_chaque_route_d_identity_est_documentee(): void
    {
        $doc = $this->openApiDocument();

        $operations = [];
        foreach ($doc['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (str_starts_with($path, '/auth') || in_array(explode('/', $path)[2] ?? '', ['users', 'roles', 'permissions'], true)) {
                    $operations["{$method} {$path}"] = $operation;
                }
            }
        }

        $this->assertCount(22, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
        }
        foreach (['post /auth/login', 'post /auth/password/forgot', 'post /auth/password/reset'] as $public) {
            $this->assertSame([], $operations[$public]['security'] ?? null, "{$public} est publique");
        }
    }

    /**
     * Une règle `confirmed` exige un champ `…_confirmation` que la `Data` ne déclare pas :
     * sans lui, la doc menait tout droit au 422 (essai staging du 2026-12-05).
     */
    public function test_les_champs_de_confirmation_sont_documentes(): void
    {
        config(['api-docs.domains' => ['Identity']]);
        $doc = $this->openApiDocument();

        foreach (['/auth/password', '/auth/password/reset', '/admin/users/{userId}/password'] as $path) {
            $schema = $this->resolve($doc, $doc['paths'][$path]['post']['requestBody']['content']['application/json']['schema']);

            $this->assertSame('string', $schema['properties']['password_confirmation']['type'] ?? null, $path);
            $this->assertContains('password_confirmation', $schema['required'] ?? [], $path);
        }

        $login = $this->resolve($doc, $doc['paths']['/auth/login']['post']['requestBody']['content']['application/json']['schema']);
        $this->assertArrayNotHasKey('password_confirmation', $login['properties']);
    }

    /**
     * Chaque réponse documentée d'Identity porte les clés de la réponse réelle, figée dans
     * les instantanés de `IdentityResponseShapeTest`.
     */
    public function test_le_schema_documente_de_chaque_reponse_d_identity_a_les_cles_servies(): void
    {
        $this->assertDocumentedKeysMatchSnapshots('identity-responses', [
            'login' => ['post', '/auth/login'], 'me' => ['get', '/auth/me'], 'profile' => ['patch', '/auth/profile'],
            'sessions' => ['get', '/auth/sessions'], 'forgot-known' => ['post', '/auth/password/forgot'],
            'users-index' => ['get', '/admin/users'], 'users-store' => ['post', '/admin/users'],
            'users-update' => ['put', '/admin/users/{userId}'], 'users-status' => ['post', '/admin/users/{userId}/status'],
            'users-password' => ['post', '/admin/users/{userId}/password'], 'roles-index' => ['get', '/admin/roles'],
            'roles-show' => ['get', '/admin/roles/{roleId}'], 'roles-store' => ['post', '/admin/roles'],
            'roles-update' => ['put', '/admin/roles/{roleId}'], 'permissions' => ['get', '/admin/permissions'],
        ]);
    }

    // ----- Booking ------------------------------------------------------------------------

    public function test_chaque_route_de_booking_est_documentee(): void
    {
        $operations = $this->bookingOperations($this->openApiDocument());

        $this->assertCount(46, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
        }
        $public = array_filter($operations, fn (string $name) => str_contains($name, ' /public/'), ARRAY_FILTER_USE_KEY);
        $this->assertCount(5, $public);
        foreach ($public as $name => $operation) {
            $this->assertSame([], $operation['security'] ?? null, "{$name} est publique");
        }
    }

    /**
     * Chaque réponse documentée de Booking porte les clés de la réponse réelle, figée dans
     * les instantanés de `BookingResponseShapeTest` (le fichier de la pièce d'identité est
     * binaire : sans instantané).
     */
    public function test_le_schema_documente_de_chaque_reponse_de_booking_a_les_cles_servies(): void
    {
        $this->assertDocumentedKeysMatchSnapshots('booking-responses', [
            'admin-index' => ['get', '/admin/bookings'], 'admin-show-subscription' => ['get', '/admin/bookings/{bookingId}'],
            'admin-assignable-drivers' => ['get', '/admin/bookings/assignable-drivers'], 'admin-quote' => ['post', '/admin/bookings/quote'],
            'admin-dashboard' => ['get', '/admin/dashboard'], 'admin-store' => ['post', '/admin/bookings'],
            'admin-update' => ['put', '/admin/bookings/{bookingId}'], 'admin-assign-driver' => ['post', '/admin/bookings/{bookingId}/assign-driver'],
            'admin-remove-driver' => ['post', '/admin/bookings/{bookingId}/remove-driver'], 'admin-status' => ['post', '/admin/bookings/{bookingId}/status'],
            'admin-reopen' => ['post', '/admin/bookings/{bookingId}/reopen'],
            'admin-transfer-subscription' => ['post', '/admin/bookings/{bookingId}/transfer-subscription'],
            'admin-terminate-subscription' => ['post', '/admin/bookings/{bookingId}/terminate-subscription'],
            'admin-renew' => ['post', '/admin/bookings/{bookingId}/renew'],
            'admin-enrollment-update' => ['put', '/admin/bookings/{bookingId}/enrollment'],
            'admin-enrollment-link' => ['post', '/admin/bookings/{bookingId}/enrollment/link'],
            'admin-pricing-show' => ['get', '/admin/settings/pricing'], 'admin-pricing-update' => ['put', '/admin/settings/pricing'],
            'admin-places-index' => ['get', '/admin/settings/popular-places'], 'admin-places-store' => ['post', '/admin/settings/popular-places'],
            'admin-places-update' => ['put', '/admin/settings/popular-places/{place}'],
            'admin-places-destroy' => ['delete', '/admin/settings/popular-places/{place}'],
            'driver-available' => ['get', '/driver/bookings/available'], 'driver-assigned' => ['get', '/driver/bookings/assigned'],
            'driver-history' => ['get', '/driver/bookings/history'], 'driver-dashboard' => ['get', '/driver/dashboard'],
            'driver-accept' => ['post', '/driver/bookings/{id}/accept'], 'driver-start' => ['post', '/driver/bookings/{id}/start'],
            'driver-complete' => ['post', '/driver/bookings/{id}/complete'], 'driver-cancel' => ['post', '/driver/bookings/{id}/cancel'],
            'driver-revoke-subscription' => ['post', '/driver/bookings/{id}/revoke-subscription'],
            'public-quote' => ['get', '/public/pricing/quote'], 'public-places' => ['get', '/public/places'],
            'public-booking-store-subscription' => ['post', '/public/bookings'],
            'public-enrollment-show' => ['get', '/public/enrollments/{token}'], 'public-enrollment-submit' => ['post', '/public/enrollments/{token}'],
        ]);
    }

    /** Un GET ne porte pas de corps : le devis public prend ses champs dans la query. */
    public function test_le_devis_public_prend_ses_parametres_dans_la_query(): void
    {
        $operation = $this->openApiDocument()['paths']['/public/pricing/quote']['get'];

        $this->assertArrayNotHasKey('requestBody', $operation);
        $parameters = array_column($operation['parameters'] ?? [], 'in', 'name');
        foreach (array_keys(CalculatePriceData::rules(new ValidationContext([], [], ValidationPath::create()))) as $field) {
            $this->assertSame('query', $parameters[$field] ?? null, $field);
        }
    }

    /** `pickup_at` est une heure murale du Bénin : lue en UTC, elle glisserait d'une heure. */
    public function test_pickup_at_est_decrit_comme_une_heure_murale(): void
    {
        $doc = $this->openApiDocument();

        foreach ([['/driver/bookings/assigned', 'get'], ['/admin/bookings/{bookingId}', 'get']] as [$path, $method]) {
            $description = $doc['paths'][$path][$method]['description'] ?? '';
            $this->assertStringContainsString('pickup_at', $description, $path);
            $this->assertStringContainsString('sans décalage', $description, $path);
        }
    }

    /**
     * Le schéma lui-même le dit, partout où `pickup_at` paraît : un développeur
     * qui lit `GET /driver/bookings/available` ne voit que le schéma.
     */
    public function test_chaque_schema_qui_porte_pickup_at_le_decrit_sans_decalage(): void
    {
        $schemas = $this->openApiDocument()['components']['schemas'] ?? [];
        $seen = 0;

        foreach ($schemas as $name => $schema) {
            if (! isset($schema['properties']['pickup_at'])) {
                continue;
            }
            $seen++;
            $this->assertStringContainsString('sans décalage', $schema['properties']['pickup_at']['description'] ?? '', $name);
        }
        $this->assertGreaterThanOrEqual(6, $seen);
    }

    /** Les lieux populaires valident à la main : leur corps est documenté depuis leurs règles. */
    public function test_les_ecritures_des_lieux_populaires_documentent_leur_corps(): void
    {
        $doc = $this->openApiDocument();

        foreach ([['/admin/settings/popular-places', 'post'], ['/admin/settings/popular-places/{place}', 'put']] as [$path, $method]) {
            $body = $doc['paths'][$path][$method]['requestBody']['content']['application/json']['schema'] ?? null;
            $this->assertNotNull($body, "{$method} {$path}");
            $schema = $this->resolve($doc, $body);
            $this->assertEqualsCanonicalizing(['name', 'landmark', 'aliases', 'lat', 'lng', 'is_active'], array_keys($schema['properties'] ?? []), $path);
            $this->assertEqualsCanonicalizing(['name', 'lat', 'lng'], $schema['required'] ?? [], $path);
        }
    }

    public function test_les_parametres_de_la_liste_des_reservations_sont_documentes(): void
    {
        $parameters = array_column($this->openApiDocument()['paths']['/admin/bookings']['get']['parameters'] ?? [], null, 'name');

        foreach (['filter[status]', 'filter[driver_id]', 'filter[kind]', 'filter[enrollment]', 'filter[search]', 'sort', 'page', 'per_page'] as $name) {
            $this->assertArrayHasKey($name, $parameters, $name);
            $this->assertSame('query', $parameters[$name]['in']);
        }
        $this->assertStringContainsString('pickup_at', $parameters['sort']['description']);
    }

    public function test_les_codes_d_erreur_metier_de_booking_sont_documentes(): void
    {
        $doc = $this->openApiDocument();

        $accept = $doc['paths']['/driver/bookings/{id}/accept']['post']['description'] ?? '';
        foreach (['BOOKING_ALREADY_TAKEN', 'NOT_FOUND', 'DRIVER_PROFILE_MISSING'] as $code) {
            $this->assertStringContainsString($code, $accept);
        }
        $submit = $doc['paths']['/public/enrollments/{token}']['post']['description'] ?? '';
        foreach (['ENROLLMENT_ALREADY_SUBMITTED', 'ENROLLMENT_LINK_EXPIRED', 'ENROLLMENT_BOOKING_CLOSED'] as $code) {
            $this->assertStringContainsString($code, $submit);
        }
    }

    public function test_une_creation_n_annonce_pas_de_200(): void
    {
        $doc = $this->openApiDocument();

        foreach (['/admin/users', '/admin/roles'] as $path) {
            $this->assertArrayHasKey('201', $doc['paths'][$path]['post']['responses'], $path);
            $this->assertArrayNotHasKey('200', $doc['paths'][$path]['post']['responses'], $path);
        }
    }

    public function test_les_routes_sans_corps_sont_documentees_en_204(): void
    {
        $doc = $this->openApiDocument();
        $routes = [
            ['post', '/auth/logout'], ['post', '/auth/logout-others'], ['post', '/auth/password'], ['post', '/auth/password/reset'],
            ['delete', '/auth/sessions/{id}'], ['delete', '/admin/users/{userId}'], ['delete', '/admin/roles/{roleId}'],
        ];

        foreach ($routes as [$method, $path]) {
            $responses = $doc['paths'][$path][$method]['responses'];
            $this->assertArrayHasKey('204', $responses, "{$method} {$path}");
            $this->assertArrayNotHasKey('200', $responses, "{$method} {$path}");
            $this->assertArrayNotHasKey('content', $responses['204'], "{$method} {$path}");
        }
    }

    public function test_les_parametres_de_la_liste_des_administrateurs_sont_documentes(): void
    {
        $parameters = array_column($this->openApiDocument()['paths']['/admin/users']['get']['parameters'] ?? [], null, 'name');

        foreach (['filter[search]', 'filter[is_active]', 'sort', 'page', 'per_page'] as $name) {
            $this->assertArrayHasKey($name, $parameters, $name);
            $this->assertSame('query', $parameters[$name]['in']);
        }
        $this->assertStringContainsString('-created_at', $parameters['sort']['description']);
    }

    public function test_les_codes_d_erreur_metier_sont_documentes(): void
    {
        $description = $this->openApiDocument()['paths']['/auth/login']['post']['description'];

        foreach (['ACCOUNT_LOCKED', 'ACCOUNT_DISABLED', 'PROFIL_AMBIGUOUS', 'LOGIN_FAILED'] as $code) {
            $this->assertStringContainsString($code, $description);
        }
    }

    // ----- Notification -------------------------------------------------------------------

    public function test_chaque_route_de_notification_est_documentee(): void
    {
        $operations = $this->operationsUnder($this->openApiDocument(), ['/notifications']);

        $this->assertCount(10, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
        $this->assertStringContainsString('Tout compte connecté', $operations['get /notifications']['description'] ?? '');
    }

    public function test_le_schema_documente_de_chaque_reponse_de_notification_a_les_cles_servies(): void
    {
        $this->assertDocumentedKeysMatchSnapshots('notification-responses', [
            'index' => ['get', '/notifications'], 'preferences' => ['get', '/notifications/preferences'],
            'preferences-update' => ['patch', '/notifications/preferences'], 'destroy-read' => ['delete', '/notifications/read'],
        ]);
    }

    /** La table `notifications` est la seule à clé entière : un uuid envoyé là répondrait 404. */
    public function test_l_identifiant_d_une_notification_est_un_entier(): void
    {
        $doc = $this->openApiDocument();

        foreach ([['patch', '/notifications/{id}/read'], ['patch', '/notifications/{id}/unread'], ['delete', '/notifications/{id}']] as [$method, $path]) {
            $parameters = array_column($doc['paths'][$path][$method]['parameters'] ?? [], null, 'name');
            $this->assertSame('path', $parameters['id']['in'] ?? null, "{$method} {$path}");
            $this->assertSame('integer', $parameters['id']['schema']['type'] ?? null, "{$method} {$path}");
        }
    }

    public function test_les_routes_sans_corps_de_notification_sont_documentees_en_204(): void
    {
        $doc = $this->openApiDocument();

        foreach (self::NOTIFICATION_NO_CONTENT as [$method, $path]) {
            $responses = $doc['paths'][$path][$method]['responses'];
            $this->assertArrayHasKey('204', $responses, "{$method} {$path}");
            $this->assertArrayNotHasKey('200', $responses, "{$method} {$path}");
        }
    }

    /**
     * Le jeton d'un appareil voyage dans le corps, aux deux routes : dans l'URL, il finirait dans
     * les journaux d'accès du serveur. Un DELETE se documente sinon en paramètres de query.
     */
    public function test_le_jeton_d_un_appareil_est_documente_dans_le_corps(): void
    {
        $doc = $this->openApiDocument();

        foreach (['post', 'delete'] as $method) {
            $operation = $doc['paths']['/notifications/devices'][$method];
            $inQuery = array_filter($operation['parameters'] ?? [], fn (array $p) => ($p['in'] ?? null) === 'query');
            $this->assertSame([], array_values($inQuery), "{$method} : aucun paramètre de query");
            $schema = $this->resolve($doc, $operation['requestBody']['content']['application/json']['schema'] ?? []);
            $this->assertArrayHasKey('token', $schema['properties'] ?? [], "{$method} : token dans le corps");
            $this->assertStringContainsString('corps', $operation['description'] ?? '', $method);
        }
    }

    public function test_la_liste_des_notifications_documente_ses_parametres(): void
    {
        $parameters = array_column($this->openApiDocument()['paths']['/notifications']['get']['parameters'] ?? [], null, 'name');

        foreach (['page', 'filter'] as $name) {
            $this->assertSame('query', $parameters[$name]['in'] ?? null, $name);
        }
        $this->assertStringContainsString('unread', $parameters['filter']['description'] ?? '');
    }

    /**
     * Un champ objet libre (`Record<…>` côté TypeScript) est un objet JSON, pas une liste : la
     * charge d'une notification (`kind`, `booking_id`, `url`) et les engagements d'une inscription.
     */
    public function test_un_objet_libre_est_documente_en_objet(): void
    {
        $schemas = $this->openApiDocument()['components']['schemas'];

        $data = $schemas['NotificationData']['properties']['data'];
        $this->assertEqualsCanonicalizing(['object', 'null'], (array) $data['type']);
        $this->assertArrayNotHasKey('items', $data);

        $commitments = $schemas['SubmitEnrollmentData']['properties']['commitments'];
        $this->assertSame('object', $commitments['type']);
        $this->assertSame(['type' => 'boolean'], $commitments['additionalProperties']);
    }

    /** Une liste de nombres n'est pas une liste de chaînes : jours de circulation, points d'un tracé. */
    public function test_une_liste_de_nombres_est_documentee_en_nombres(): void
    {
        $schemas = $this->openApiDocument()['components']['schemas'];

        $this->assertSame(['type' => ['array', 'null'], 'items' => ['type' => 'number']], $schemas['AdminBookingDetailData']['properties']['circulation_days']);
        $this->assertSame(
            ['type' => ['array', 'null'], 'items' => ['type' => 'array', 'items' => ['type' => 'number'], 'minItems' => 2, 'maxItems' => 2]],
            $schemas['TripPathData']['properties']['coordinates'],
        );
    }

    // ----- Finance ------------------------------------------------------------------------

    public function test_chaque_route_de_finance_est_documentee(): void
    {
        $operations = $this->operationsUnder($this->openApiDocument(), self::FINANCE_PREFIXES);

        $this->assertCount(42, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
    }

    /**
     * Chaque réponse JSON documentée de Finance porte les clés de la réponse réelle, figée dans
     * les instantanés de `FinanceResponseShapeTest` (les fichiers sont vérifiés à part).
     */
    public function test_le_schema_documente_de_chaque_reponse_de_finance_a_les_cles_servies(): void
    {
        $this->assertDocumentedKeysMatchSnapshots('finance-responses', [
            'payments-index' => ['get', '/admin/payments'], 'payments-show' => ['get', '/admin/payments/{paymentId}'],
            'payable-drivers' => ['get', '/admin/payments/payable-drivers'],
            'payments-store' => ['post', '/admin/payments'], 'payments-update' => ['put', '/admin/payments/{paymentId}'],
            'payments-validate' => ['post', '/admin/payments/{paymentId}/validate'],
            'payments-collected-on' => ['patch', '/admin/payments/{paymentId}/collected-on'],
            'payments-cancel' => ['post', '/admin/payments/{paymentId}/cancel'],
            'payments-validate-batch' => ['post', '/admin/payments/validate-batch'],
            'payments-cancel-batch' => ['post', '/admin/payments/cancel-batch'],
            'payments-purge-cancelled' => ['delete', '/admin/payments/cancelled'],
            'generation-preview' => ['post', '/admin/driver-contracts/{id}/payments/preview'],
            'generation-generate' => ['post', '/admin/driver-contracts/{id}/payments/generate'],
            'commissions-index' => ['get', '/admin/commissions'], 'commissions-show' => ['get', '/admin/commissions/{commissionId}'],
            'commissions-cancel' => ['post', '/admin/commissions/{commissionId}/cancel'],
            'statements-index' => ['get', '/admin/remuneration-statements'],
            'statements-show-draft' => ['get', '/admin/remuneration-statements/{id}'],
            'statements-update' => ['patch', '/admin/remuneration-statements/{id}'],
            'statements-generate' => ['post', '/admin/remuneration-statements/generate'],
            'statements-validate' => ['post', '/admin/remuneration-statements/{id}/validate'],
            'statements-send' => ['post', '/admin/remuneration-statements/{id}/send'],
            'statements-cancel' => ['post', '/admin/remuneration-statements/{id}/cancel'],
            'statements-purge-cancelled' => ['delete', '/admin/remuneration-statements/cancelled'],
            'statements-regenerate-pdf' => ['post', '/admin/remuneration-statements/{id}/pdf'],
            'disbursements-index' => ['get', '/admin/vehicle-contracts/{contractId}/disbursements'],
            'disbursements-store' => ['post', '/admin/vehicle-contracts/{contractId}/disbursements'],
            'disbursements-update' => ['patch', '/admin/disbursements/{id}'],
            'disbursements-contracts' => ['get', '/admin/disbursements/contracts'],
            'disbursements-cancel' => ['post', '/admin/disbursements/{id}/cancel'],
            'driver-finance' => ['get', '/driver/finance'],
            'owner-statements' => ['get', '/owner/vehicles/{id}/statements'],
            'owner-disbursements' => ['get', '/owner/vehicles/{id}/disbursements'],
            'owner-earnings' => ['get', '/owner/earnings'],
        ]);
    }

    /** Chaque bloc du tableau de bord porte les clés de la réponse réelle, figée par le test de son domaine. */
    public function test_le_schema_documente_de_chaque_bloc_du_tableau_de_bord_a_les_cles_servies(): void
    {
        $this->assertDocumentedKeysMatchSnapshots('dashboard-responses', [
            'finance' => ['get', '/admin/dashboard/finance'],
            'finance-detail' => ['get', '/admin/dashboard/finance/{measure}'],
            'vehicles' => ['get', '/admin/dashboard/vehicles'],
            'todo' => ['get', '/admin/dashboard/todo'],
            'bookings' => ['get', '/admin/dashboard/bookings'],
            'subscriptions' => ['get', '/admin/dashboard/subscriptions'],
            'trips' => ['get', '/admin/dashboard/trips'],
            'drivers' => ['get', '/admin/dashboard/drivers'],
            'trip-path' => ['get', '/admin/dashboard/trips/path'],
        ]);
    }

    /**
     * Un paiement saisi à la main naît validé (instantané `payments-store`) : la doc ne doit pas
     * l'annoncer en attente, il ne se modifierait ni ne se supprimerait (essai staging du 07/12).
     */
    public function test_la_creation_d_un_paiement_est_decrite_avec_le_statut_servi(): void
    {
        $served = json_decode((string) file_get_contents(base_path('tests/Fixtures/finance-responses/payments-store.json')), true);
        $description = $this->openApiDocument()['paths']['/admin/payments']['post']['description'] ?? '';

        $this->assertSame('completed', $served['body']['payment']['status']);
        $this->assertStringContainsString('naît VALIDÉ', $description);
        $this->assertStringNotContainsString('en attente', $description);
    }

    /**
     * Ce que la doc de Finance affirme suit le code des actions (relecture du 07/12) : compteurs
     * de toute la table, commission hors abonnement, `remove_proof` en `1`/`0` (règle `boolean`
     * en multipart), encaissement par défaut au jour même, date future refusée, contrats finis
     * écartés de la génération, limite de téléchargements réglable.
     */
    public function test_les_affirmations_de_la_doc_de_finance_suivent_le_code(): void
    {
        $paths = $this->openApiDocument()['paths'];
        $text = fn (string $path, string $method) => $paths[$path][$method]['description'] ?? '';

        foreach (['/admin/payments', '/admin/commissions'] as $path) {
            $this->assertStringContainsString('quels que soient les filtres', $text($path, 'get'), $path);
            $this->assertStringNotContainsString('ensemble filtré', $text($path, 'get'), $path);
        }
        $this->assertStringContainsString('hors abonnement', $text('/admin/commissions', 'get'));
        $this->assertStringContainsString('`remove_proof=1`', $text('/admin/disbursements/{id}', 'patch'));
        $this->assertStringContainsString('aujourd\'hui', $text('/admin/payments/{paymentId}/validate', 'post'));
        foreach (['/admin/payments/{paymentId}/validate', '/admin/payments/{paymentId}/collected-on'] as $path) {
            $this->assertStringContainsString('dans le futur', $text($path, str_ends_with($path, 'validate') ? 'post' : 'patch'), $path);
        }
        $this->assertStringContainsString('terminés avant le mois', $text('/admin/remuneration-statements/generate', 'post'));
        $this->assertStringContainsString('trois par défaut', $text('/owner/statements/{id}/pdf', 'get'));
    }

    /** Un PDF ou une preuve ne se lisent pas en JSON : la doc les annonce comme des fichiers. */
    public function test_les_fichiers_sont_documentes_comme_des_fichiers(): void
    {
        $doc = $this->openApiDocument();
        $files = [
            ['/admin/remuneration-statements/{id}/pdf', 'application/pdf'],
            ['/owner/statements/{id}/pdf', 'application/pdf'],
            ['/admin/disbursements/{id}/proof', 'application/octet-stream'],
            ['/owner/disbursements/{id}/proof', 'application/octet-stream'],
            ['/admin/bookings/{bookingId}/enrollment/id-document', 'application/octet-stream'],
        ];

        foreach ($files as [$path, $mediaType]) {
            $content = $doc['paths'][$path]['get']['responses']['200']['content'] ?? null;
            $this->assertNotNull($content, $path);
            $this->assertArrayNotHasKey('application/json', $content, $path);
            $this->assertSame(['type' => 'string', 'format' => 'binary'], $content[$mediaType]['schema'] ?? null, $path);
        }
    }

    /** La preuve d'un versement est un fichier : le corps part en multipart. */
    public function test_un_versement_s_envoie_en_multipart(): void
    {
        $doc = $this->openApiDocument();

        foreach ([['/admin/vehicle-contracts/{contractId}/disbursements', 'post'], ['/admin/disbursements/{id}', 'patch']] as [$path, $method]) {
            $schema = $doc['paths'][$path][$method]['requestBody']['content']['multipart/form-data']['schema'] ?? null;
            $this->assertNotNull($schema, "{$method} {$path}");
            $this->assertSame('binary', $this->resolve($doc, $schema)['properties']['proof']['format'] ?? null, "{$method} {$path}");
        }
        $this->assertStringContainsString('_method=PATCH', $doc['paths']['/admin/disbursements/{id}']['patch']['description'] ?? '');
    }

    public function test_les_codes_des_pdf_sont_documentes(): void
    {
        $doc = $this->openApiDocument();

        $owner = $doc['paths']['/owner/statements/{id}/pdf']['get']['description'] ?? '';
        foreach (['STATEMENT_PDF_EXPIRED', 'STATEMENT_NOT_READY', 'STATEMENT_DOWNLOAD_LIMIT'] as $code) {
            $this->assertStringContainsString($code, $owner);
        }
        $this->assertStringContainsString('STATEMENT_PDF_EXPIRED', $doc['paths']['/admin/remuneration-statements/{id}/pdf']['get']['description'] ?? '');
    }

    /** Les filtres sont lus dans l'action de chaque liste, pour qu'un filtre ajouté sans doc fasse échouer le test. */
    public function test_les_listes_de_finance_documentent_leurs_parametres(): void
    {
        $doc = $this->openApiDocument();
        $lists = [
            '/admin/payments' => 'ListPayments', '/admin/commissions' => 'ListCommissions',
            '/admin/remuneration-statements' => 'ListRemunerationStatements',
        ];

        foreach ($lists as $path => $action) {
            $source = (string) file_get_contents(app_path("Domains/Finance/Application/Actions/{$action}.php"));
            preg_match_all("/(?:ListQuery::(?:exact|uuid|date|boolean)|AllowedFilter::callback)\\('([a-z_]+)'/", $source, $matches);
            $filters = array_map(fn (string $name) => "filter[{$name}]", $matches[1]);
            if (str_contains($source, 'ListQuery::search(')) {
                $filters[] = 'filter[search]';
            }
            $this->assertNotEmpty($matches[1], $action);

            $parameters = array_column($doc['paths'][$path]['get']['parameters'] ?? [], null, 'name');
            foreach ([...$filters, 'page', 'per_page', 'sort'] as $name) {
                $this->assertSame('query', $parameters[$name]['in'] ?? null, "{$path} : {$name}");
            }
        }

        $parameters = array_column($doc['paths']['/driver/finance']['get']['parameters'] ?? [], null, 'name');
        $this->assertSame('query', $parameters['page']['in'] ?? null);
    }

    public function test_chaque_route_de_fleet_est_documentee(): void
    {
        $operations = $this->fleetOperations($this->openApiDocument());

        $this->assertCount(43, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
    }

    /**
     * Chaque réponse JSON documentée de Fleet porte les clés de la réponse réelle, figée dans
     * les instantanés de `FleetResponseShapeTest` (les fichiers sont vérifiés à part).
     */
    public function test_le_schema_documente_de_chaque_reponse_de_fleet_a_les_cles_servies(): void
    {
        $contract = '/admin/vehicle-contracts/{contractId}';
        $step = "{$contract}/preparation-steps/{stepId}";

        $this->assertDocumentedKeysMatchSnapshots('fleet-responses', [
            'owners-index' => ['get', '/admin/owners'], 'owners-store' => ['post', '/admin/owners'],
            'owners-available-vehicles' => ['get', '/admin/owners/available-vehicles'],
            'owners-show' => ['get', '/admin/owners/{ownerId}'], 'owners-update' => ['put', '/admin/owners/{ownerId}'],
            'owners-dossier' => ['get', '/admin/owners/{ownerId}/dossier'],
            'owners-password' => ['post', '/admin/owners/{ownerId}/password'],
            'owners-toggle-status' => ['post', '/admin/owners/{ownerId}/toggle-status'],
            'vehicles-index' => ['get', '/admin/vehicles'], 'vehicles-store' => ['post', '/admin/vehicles'],
            'vehicles-show-driven' => ['get', '/admin/vehicles/{vehicleId}'], 'vehicles-update' => ['put', '/admin/vehicles/{vehicleId}'],
            'contracts-index' => ['get', '/admin/vehicle-contracts'], 'contracts-store' => ['post', '/admin/vehicle-contracts'],
            'contracts-defaults' => ['get', '/admin/vehicle-contracts/defaults'],
            'contracts-show-active' => ['get', $contract], 'contracts-update' => ['put', $contract],
            'contracts-invested-amount' => ['patch', "{$contract}/invested-amount"],
            'contracts-settle' => ['post', "{$contract}/settle"],
            'preparation-store' => ['post', "{$contract}/preparation-steps"],
            'preparation-done' => ['patch', $step], 'preparation-destroy' => ['delete', $step],
            'preparation-proof-attach' => ['post', "{$step}/proof"], 'preparation-proof-remove' => ['delete', "{$step}/proof"],
            'internal-available-drivers' => ['get', '/admin/internal-assignments/available-drivers'],
            'internal-end' => ['post', '/admin/internal-assignments/{assignmentId}/end'],
            'internal-store' => ['post', "{$contract}/internal-assignments"],
            'settings-contracts-show' => ['get', '/admin/settings/vehicle-contracts'],
            'settings-contracts-update' => ['put', '/admin/settings/vehicle-contracts'],
            'settings-preparation-show' => ['get', '/admin/settings/preparation-steps'],
            'settings-preparation-update' => ['put', '/admin/settings/preparation-steps'],
            'owner-vehicles' => ['get', '/owner/vehicles'], 'owner-vehicle-driven' => ['get', '/owner/vehicles/{id}'],
            'owner-vehicle-pauses' => ['get', '/owner/vehicles/{id}/pauses'],
            'owner-vehicle-payments' => ['get', '/owner/vehicles/{id}/payments'],
            'owner-vehicle-payment-list' => ['get', '/owner/vehicles/{id}/payment-list'],
        ]);
    }

    /** Deux agents « affectables », deux schémas : celui d'une course et celui d'une affectation interne. */
    public function test_les_deux_agents_affectables_ont_chacun_leur_schema(): void
    {
        $doc = $this->openApiDocument();

        $this->assertArrayHasKey('active_bookings_count', $doc['components']['schemas']['AssignableDriverData']['properties'] ?? []);
        $this->assertArrayNotHasKey('active_bookings_count', $doc['components']['schemas']['InternalAssignmentCandidateData']['properties'] ?? []);

        $schema = $doc['paths']['/admin/internal-assignments/available-drivers']['get']['responses']['200']['content']['application/json']['schema'];
        $this->assertSame('#/components/schemas/InternalAssignmentCandidateData', $schema['items']['$ref'] ?? null);
    }

    public function test_les_preuves_de_preparation_sont_des_fichiers(): void
    {
        $doc = $this->openApiDocument();
        $admin = '/admin/vehicle-contracts/{contractId}/preparation-steps/{stepId}/proof';

        foreach ([$admin, '/owner/vehicles/{id}/preparation-steps/{stepId}/proof'] as $path) {
            $content = $doc['paths'][$path]['get']['responses']['200']['content'] ?? null;
            $this->assertNotNull($content, $path);
            $this->assertArrayNotHasKey('application/json', $content, $path);
            $this->assertSame(['type' => 'string', 'format' => 'binary'], $content['application/octet-stream']['schema'] ?? null, $path);
        }

        $schema = $doc['paths'][$admin]['post']['requestBody']['content']['multipart/form-data']['schema'] ?? null;
        $this->assertNotNull($schema);
        $this->assertSame('binary', $this->resolve($doc, $schema)['properties']['file']['format'] ?? null);
    }

    /** Les codes sont lus dans le code : un refus ajouté sans doc fait échouer le test. */
    public function test_les_refus_de_fleet_sont_documentes(): void
    {
        $codes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domains/Fleet')));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all("/ApiException\\(\\s*\\d{3},\\s*'([A-Z_]+)'/", (string) file_get_contents($file->getPathname()), $matches);
                $codes = [...$codes, ...$matches[1]];
            }
        }
        $this->assertNotEmpty($codes);

        $descriptions = implode("\n", array_map(fn (array $operation) => $operation['description'] ?? '', $this->fleetOperations($this->openApiDocument())));
        foreach (array_unique($codes) as $code) {
            $this->assertStringContainsString($code, $descriptions, "{$code} absent de la doc de Fleet");
        }
    }

    /** Les filtres sont lus dans l'action de chaque liste, pour qu'un filtre ajouté sans doc fasse échouer le test. */
    public function test_les_listes_de_fleet_documentent_leurs_parametres(): void
    {
        $doc = $this->openApiDocument();
        $lists = [
            '/admin/owners' => 'Fleet/Application/Actions/ListOwners', '/admin/vehicles' => 'Fleet/Application/Actions/ListVehicles',
            '/admin/vehicle-contracts' => 'Fleet/Application/Actions/ListVehicleContracts',
            '/owner/vehicles/{id}/payment-list' => 'Finance/Application/Actions/ListOwnerVehiclePayments',
        ];

        foreach ($lists as $path => $action) {
            $source = (string) file_get_contents(app_path("Domains/{$action}.php"));
            preg_match_all("/(?:exact|boolean|callback)\\('([a-z_]+)'/", $source, $matches);
            $filters = array_map(fn (string $name) => "filter[{$name}]", $matches[1]);
            if (str_contains($source, 'ListQuery::search(')) {
                $filters[] = 'filter[search]';
            }

            $parameters = array_column($doc['paths'][$path]['get']['parameters'] ?? [], null, 'name');
            foreach ([...$filters, 'page', 'per_page', 'sort'] as $name) {
                $this->assertSame('query', $parameters[$name]['in'] ?? null, "{$path} : {$name}");
            }
        }
    }

    public function test_chaque_route_de_workforce_est_documentee(): void
    {
        $operations = $this->workforceOperations($this->openApiDocument());

        $this->assertCount(34, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
    }

    /**
     * Chaque réponse JSON documentée de Workforce porte les clés de la réponse réelle, figée
     * dans les instantanés de `WorkforceResponseShapeTest`.
     */
    public function test_le_schema_documente_de_chaque_reponse_de_workforce_a_les_cles_servies(): void
    {
        $driver = '/admin/drivers/{driverId}';
        $contract = '/admin/driver-contracts/{contractId}';

        $this->assertDocumentedKeysMatchSnapshots('workforce-responses', [
            'drivers-index' => ['get', '/admin/drivers'], 'drivers-store' => ['post', '/admin/drivers'],
            'drivers-owners-for-new-contract' => ['get', '/admin/drivers/owners-for-new-contract'],
            'drivers-show-effective' => ['get', $driver], 'drivers-show-provisional' => ['get', $driver],
            'drivers-show-former' => ['get', $driver],
            'drivers-update-put' => ['put', $driver], 'drivers-update-patch' => ['patch', $driver],
            'drivers-toggle-status' => ['post', "{$driver}/toggle-status"], 'drivers-password' => ['post', "{$driver}/password"],
            'contracts-index' => ['get', '/admin/driver-contracts'],
            'contracts-assignable-vehicles' => ['get', '/admin/driver-contracts/assignable-vehicles'],
            'contracts-show-effective' => ['get', $contract], 'contracts-show-provisional' => ['get', $contract],
            'contracts-update' => ['put', $contract], 'contracts-end' => ['post', "{$contract}/end"],
            'contracts-confirm-start' => ['post', "{$contract}/confirm-start"],
            'contracts-postpone-start' => ['post', "{$contract}/postpone-start"],
            'contracts-reopen' => ['post', "{$contract}/reopen"],
            'leaves-index' => ['get', '/admin/leaves'], 'leaves-show' => ['get', '/admin/leaves/{driverId}'],
            'leaves-requests' => ['get', '/admin/leave-requests'],
            'leaves-approve' => ['post', '/admin/leave-requests/{id}/approve'],
            'leaves-reject' => ['post', '/admin/leave-requests/{id}/reject'],
            'leaves-store-ongoing' => ['post', "{$driver}/leaves/ongoing"],
            'leaves-store-historical' => ['post', "{$driver}/leaves/historical"],
            'leaves-end' => ['patch', '/admin/leaves/{id}/end'],
            'leaves-update-historical' => ['patch', '/admin/leaves/{id}/historical'],
            'leaves-update-ongoing' => ['patch', '/admin/leaves/{id}/ongoing'],
            'driver-leaves-index' => ['get', '/driver/leaves'], 'driver-leaves-store' => ['post', '/driver/leaves'],
        ]);
    }

    /** L'instantané des propriétaires à reconduire est une liste vide : le schéma de ses éléments est vérifié ici. */
    public function test_les_proprietaires_a_reconduire_sont_documentes_en_liste(): void
    {
        $doc = $this->openApiDocument();
        $schema = $doc['paths']['/admin/drivers/owners-for-renewal']['get']['responses']['200']['content']['application/json']['schema'] ?? [];

        $this->assertSame('array', $schema['type'] ?? null);
        $this->assertSame('#/components/schemas/AdminOwnerRenewalOptionData', $schema['items']['$ref'] ?? null);
    }

    /** En mode `new`, sans propriétaire ni véhicule, l'agent naît sans contrat : la doc ne promet pas le contraire. */
    public function test_la_creation_d_un_agent_ne_promet_pas_toujours_un_contrat(): void
    {
        $description = $this->openApiDocument()['paths']['/admin/drivers']['post']['description'] ?? '';

        $this->assertStringContainsString('sans propriétaire ni véhicule', $description);
    }

    public function test_la_modification_d_un_agent_existe_en_put_et_en_patch(): void
    {
        $path = $this->openApiDocument()['paths']['/admin/drivers/{driverId}'] ?? [];

        $this->assertArrayHasKey('put', $path);
        $this->assertArrayHasKey('patch', $path);
        $this->assertNotNull($path['put']['requestBody'] ?? null);
        $this->assertSame($path['put']['requestBody'], $path['patch']['requestBody'] ?? null);
    }

    public function test_le_choix_sans_contrat_est_documente(): void
    {
        $doc = $this->openApiDocument();
        $schema = $doc['paths']['/admin/drivers/{driverId}']['put']['requestBody']['content']['application/json']['schema'] ?? [];
        $ownerMode = $this->resolve($doc, $this->resolve($doc, $schema)['properties']['owner_mode'] ?? []);

        $this->assertEqualsCanonicalizing(['none', 'existing', 'renewal'], $ownerMode['enum'] ?? []);
    }

    /** Les codes sont lus dans le code : un refus ajouté sans doc fait échouer le test. */
    public function test_les_refus_de_workforce_sont_documentes(): void
    {
        $codes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domains/Workforce')));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all("/ApiException\\(\\s*\\d{3},\\s*'([A-Z_]+)'/", (string) file_get_contents($file->getPathname()), $matches);
                $codes = [...$codes, ...$matches[1]];
            }
        }
        $this->assertNotEmpty($codes);

        $descriptions = implode("\n", array_map(fn (array $operation) => $operation['description'] ?? '', $this->workforceOperations($this->openApiDocument())));
        foreach (array_unique($codes) as $code) {
            $this->assertStringContainsString($code, $descriptions, "{$code} absent de la doc de Workforce");
        }
    }

    /** Les filtres sont lus dans l'action de chaque liste, pour qu'un filtre ajouté sans doc fasse échouer le test. */
    public function test_les_listes_de_workforce_documentent_leurs_parametres(): void
    {
        $doc = $this->openApiDocument();
        $lists = [
            '/admin/drivers' => 'ListDrivers', '/admin/driver-contracts' => 'ListDriverContracts',
            '/admin/leaves' => 'ListDriverLeaveSummaries',
        ];

        foreach ($lists as $path => $action) {
            $source = (string) file_get_contents(app_path("Domains/Workforce/Application/Actions/{$action}.php"));
            preg_match_all("/(?:exact|boolean|callback)\\('([a-z_]+)'/", $source, $matches);
            $names = $matches[1];
            if (str_contains($source, 'ListQuery::search(')) {
                $names[] = 'search';
            }
            if (preg_match("/FILTERS = \\[([^\\]]*)\\]/", $source, $constant)) {
                preg_match_all("/'([a-z_]+)'/", $constant[1], $listed);
                $names = [...$names, ...$listed[1]];
            }
            $filters = array_map(fn (string $name) => "filter[{$name}]", array_diff($names, ['total_trips', 'vehicle_number']));

            $parameters = array_column($doc['paths'][$path]['get']['parameters'] ?? [], null, 'name');
            foreach ([...$filters, 'page', 'per_page', 'sort'] as $name) {
                $this->assertSame('query', $parameters[$name]['in'] ?? null, "{$path} : {$name}");
            }
        }
    }

    /**
     * La doc s'adresse à un développeur externe : aucune description publiée ne parle de la
     * mise en oeuvre. Les descriptions de réponse, que Scramble remplit du nom de la `Data`,
     * sont écartées.
     */
    public function test_aucune_description_publiee_ne_parle_de_la_mise_en_oeuvre(): void
    {
        $patterns = [
            '/Blade|try\/catch|catch\b|Controller|::|\(\)|laravel|spatie|Exception|throttling|injection/i',
            '/\b[A-Z][a-zA-Z]+(Data|Action)\b/',
            // Une date de livraison ; l'exemple d'horodatage `2026-10-05T08:00:00` n'est pas visé.
            '/\b\d{4}-\d{2}-\d{2}\b/',
        ];
        $offending = [];
        $walk = function (mixed $node, string $path) use (&$walk, &$offending, $patterns): void {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                $here = "{$path}/{$key}";
                if (in_array($key, ['summary', 'description'], true) && is_string($value)) {
                    if (preg_match('#/responses/[^/]+/description$#', $here)) {
                        continue;
                    }
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $value, $match)) {
                            $offending[] = "{$here} : « {$match[0]} »";
                        }
                    }
                } else {
                    $walk($value, $here);
                }
            }
        };
        $walk($this->openApiDocument(), '');

        $this->assertSame([], $offending, implode("\n", $offending));
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $routes  instantané → [méthode, chemin]
     */
    private function assertDocumentedKeysMatchSnapshots(string $dir, array $routes): void
    {
        $doc = $this->openApiDocument();

        foreach ($routes as $snapshot => [$method, $path]) {
            $served = json_decode((string) file_get_contents(base_path("tests/Fixtures/{$dir}/{$snapshot}.json")), true);
            $operation = $doc['paths'][$path][$method] ?? null;
            $this->assertNotNull($operation, "{$method} {$path} absent de la doc");

            $response = $operation['responses'][(string) $served['status']] ?? null;
            $this->assertNotNull($response, "{$snapshot} : statut {$served['status']} non documenté");
            $schema = $this->resolve($doc, $response['content']['application/json']['schema']);

            if (array_is_list($served['body'])) {
                $this->assertNotEmpty($served['body'], "{$snapshot} : liste vide, rien à comparer");
                $this->assertSame('array', $schema['type'], $snapshot);
                $this->assertEqualsCanonicalizing(array_keys($served['body'][0]), array_keys($this->resolve($doc, $schema['items'])['properties']), $snapshot);
            } else {
                $this->assertEqualsCanonicalizing(array_keys($served['body']), array_keys($schema['properties'] ?? []), $snapshot);
            }
        }
    }

    public function test_chaque_route_des_communiques_est_documentee(): void
    {
        $operations = $this->operationsUnder($this->openApiDocument(), self::ANNOUNCEMENT_PREFIXES);

        $this->assertCount(21, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
    }

    /**
     * Chaque réponse JSON documentée des communiqués porte les clés de la réponse réelle, figée
     * dans les instantanés de `AnnouncementResponseShapeTest`.
     */
    public function test_le_schema_documente_de_chaque_reponse_des_communiques_a_les_cles_servies(): void
    {
        $base = '/admin/announcements';
        $one = "{$base}/{announcement}";

        $this->assertDocumentedKeysMatchSnapshots('announcement-responses', [
            'admin-index' => ['get', $base], 'admin-index-sent' => ['get', $base],
            'admin-show-sent' => ['get', $one], 'admin-show-draft' => ['get', $one],
            'admin-recipients' => ['get', "{$one}/recipients"],
            'admin-preview' => ['post', "{$base}/recipients/preview"],
            'admin-search' => ['get', "{$base}/recipients/search"],
            'admin-new-recipients' => ['get', "{$one}/recipients/new"],
            'admin-store' => ['post', $base], 'admin-update' => ['put', $one],
            'admin-add-attachment' => ['post', "{$one}/attachments"],
            'admin-remove-attachment' => ['delete', "{$one}/attachments/{attachment}"],
            'admin-send' => ['post', "{$one}/send"], 'admin-remind' => ['post', "{$one}/remind"],
            'admin-add-recipients' => ['post', "{$one}/recipients"],
            'admin-duplicate' => ['post', "{$one}/duplicate"], 'admin-withdraw' => ['post', "{$one}/withdraw"],
            'my-index' => ['get', '/announcements'], 'my-unread-count' => ['get', '/announcements/unread-count'],
            'my-show' => ['get', '/announcements/{announcement}'],
        ]);
    }

    public function test_la_suppression_d_un_brouillon_repond_sans_contenu(): void
    {
        $responses = $this->openApiDocument()['paths']['/admin/announcements/{announcement}']['delete']['responses'] ?? [];

        $this->assertArrayHasKey('204', $responses);
        $this->assertArrayNotHasKey('200', $responses);
    }

    /** La relance vise tout l'envoi d'origine ; seul un ajout récent est écarté. La recherche lit l'e-mail. */
    public function test_la_relance_et_la_recherche_sont_decrites_comme_le_code(): void
    {
        $paths = $this->openApiDocument()['paths'];
        $remind = $paths['/admin/announcements/{announcement}/remind']['post']['description'] ?? '';
        $search = $paths['/admin/announcements/recipients/search']['get']['description'] ?? '';

        $this->assertStringContainsString('ajoutée après l\'envoi', $remind);
        $this->assertStringContainsString('l\'e-mail', $search);
        $this->assertStringNotContainsString('l\'adresse', $search);
    }

    /** Les pièces jointes se téléchargent comme des fichiers, et s'envoient en multipart. */
    public function test_les_pieces_jointes_sont_des_fichiers(): void
    {
        $doc = $this->openApiDocument();

        foreach (['/admin/announcements/{announcement}/attachments/{attachment}', '/announcements/{announcement}/attachments/{attachment}'] as $path) {
            $content = $doc['paths'][$path]['get']['responses']['200']['content'] ?? null;
            $this->assertNotNull($content, $path);
            $this->assertArrayNotHasKey('application/json', $content, $path);
            $this->assertSame(['type' => 'string', 'format' => 'binary'], $content['application/octet-stream']['schema'] ?? null, $path);
        }

        $schema = $doc['paths']['/admin/announcements/{announcement}/attachments']['post']['requestBody']['content']['multipart/form-data']['schema'] ?? null;
        $this->assertNotNull($schema);
        $this->assertSame('binary', $this->resolve($doc, $schema)['properties']['file']['format'] ?? null);
    }

    /** Les codes sont lus dans le code : un refus ajouté sans doc fait échouer le test. */
    public function test_les_refus_des_communiques_sont_documentes(): void
    {
        $codes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domains/Announcement')));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                preg_match_all("/ApiException\\(\\s*\\d{3},\\s*'([A-Z_]+)'/", (string) file_get_contents($file->getPathname()), $matches);
                $codes = [...$codes, ...$matches[1]];
            }
        }
        $this->assertNotEmpty($codes);

        $descriptions = implode("\n", array_map(fn (array $operation) => $operation['description'] ?? '', $this->operationsUnder($this->openApiDocument(), self::ANNOUNCEMENT_PREFIXES)));
        foreach (array_unique($codes) as $code) {
            $this->assertStringContainsString($code, $descriptions, "{$code} absent de la doc des communiqués");
        }
    }

    public function test_les_listes_des_communiques_documentent_leurs_parametres(): void
    {
        $doc = $this->openApiDocument();
        $lists = [
            '/admin/announcements' => ['filter[status]', 'sort', 'page', 'per_page'],
            '/admin/announcements/{announcement}/recipients' => ['filter[read]', 'page', 'per_page'],
            '/announcements' => ['page', 'per_page'],
            '/admin/announcements/recipients/search' => ['q', 'announcement_id'],
        ];

        foreach ($lists as $path => $names) {
            $parameters = array_column($doc['paths'][$path]['get']['parameters'] ?? [], null, 'name');
            foreach ($names as $name) {
                $this->assertSame('query', $parameters[$name]['in'] ?? null, "{$path} : {$name}");
            }
        }
    }

    public function test_chaque_route_du_glossaire_est_documentee(): void
    {
        $operations = $this->operationsUnder($this->openApiDocument(), self::CONTENT_PREFIXES);

        $this->assertCount(5, $operations, implode(', ', array_keys($operations)));
        foreach ($operations as $name => $operation) {
            $this->assertNotSame('', $operation['summary'] ?? '', "{$name} sans résumé");
            $this->assertNotSame([], $operation['security'] ?? null, "{$name} exige un jeton");
        }
    }

    /**
     * Chaque réponse JSON documentée du glossaire porte les clés de la réponse réelle, figée
     * dans les instantanés de `ContentResponseShapeTest` ; la liste du propriétaire, par ses éléments.
     */
    public function test_le_schema_documente_de_chaque_reponse_du_glossaire_a_les_cles_servies(): void
    {
        $one = '/admin/glossary/terms/{id}';

        $this->assertDocumentedKeysMatchSnapshots('content-responses', [
            'admin-show' => ['get', '/admin/glossary'],
            'admin-store' => ['post', '/admin/glossary/terms'],
            'admin-update-definition' => ['patch', $one], 'admin-update-visibility' => ['patch', $one],
            'admin-update-rename' => ['patch', $one],
            'admin-destroy' => ['delete', $one],
            'owner-index' => ['get', '/owner/glossary'],
        ]);
    }

    /** « Tout montrer » n'envoie que `is_visible` : la doc de la modification n'exige aucun champ. */
    public function test_la_modification_d_un_terme_n_exige_aucun_champ(): void
    {
        $paths = $this->openApiDocument()['paths'];
        $patch = $paths['/admin/glossary/terms/{id}']['patch']['requestBody']['content']['application/json']['schema'] ?? [];
        $post = $paths['/admin/glossary/terms']['post']['requestBody']['content']['application/json']['schema'] ?? [];

        $this->assertEqualsCanonicalizing(['term', 'definition', 'is_visible'], array_keys($patch['properties'] ?? []));
        $this->assertSame([], $patch['required'] ?? []);
        $this->assertEqualsCanonicalizing(['term', 'definition'], $post['required'] ?? []);
    }

    public function test_les_ecritures_du_glossaire_rendent_le_glossaire_entier(): void
    {
        $doc = $this->openApiDocument();
        $schemaOf = fn (string $path, string $method) => $this->resolve($doc, $doc['paths'][$path][$method]['responses']['200']['content']['application/json']['schema'] ?? []);
        $show = $schemaOf('/admin/glossary', 'get');

        $this->assertArrayHasKey('terms', $show['properties'] ?? []);
        foreach ([['/admin/glossary/terms', 'post'], ['/admin/glossary/terms/{id}', 'patch'], ['/admin/glossary/terms/{id}', 'delete']] as [$path, $method]) {
            $this->assertSame($show, $schemaOf($path, $method), "{$method} {$path}");
        }
    }

    /** Le journal d'activité est un écran interne de l'administrateur : il n'est pas publié (2026-12-11). */
    public function test_le_journal_d_activite_n_est_pas_publie(): void
    {
        $this->assertSame([], $this->operationsUnder($this->openApiDocument(), ['/admin/activity-log']));
        $this->assertNotContains('Audit', config('api-docs.domains'));
    }

    /** La doc propose staging par défaut pour essayer les routes ; la production reste dans la liste. */
    public function test_staging_est_le_serveur_propose_par_defaut(): void
    {
        $servers = array_column($this->openApiDocument()['servers'] ?? [], 'url');

        $this->assertSame(['https://api-staging.chictuktuk.com/api/v1', 'https://api.chictuktuk.com/api/v1'], $servers);
    }

    /**
     * Les opérations dont le chemin commence par l'un des préfixes, par « méthode chemin ».
     *
     * @param  array<string, mixed>  $doc
     * @param  list<string>  $prefixes
     * @return array<string, array<string, mixed>>
     */
    private function operationsUnder(array $doc, array $prefixes): array
    {
        $operations = [];
        foreach ($doc['paths'] as $path => $methods) {
            foreach ($methods as $method => $operation) {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($path, $prefix)) {
                        $operations["{$method} {$path}"] = $operation;
                    }
                }
            }
        }

        return $operations;
    }

    /**
     * Les opérations de Fleet : ses préfixes, moins les routes de Finance qui s'y logent
     * (versements d'un contrat, fiches et versements d'un véhicule du propriétaire).
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, array<string, mixed>>
     */
    private function fleetOperations(array $doc): array
    {
        return array_filter(
            $this->operationsUnder($doc, self::FLEET_PREFIXES),
            fn (string $name) => ! preg_match('#/(disbursements|statements)(/|$)#', $name),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Les opérations de Booking : ses préfixes, moins les blocs du tableau de bord tenus par
     * Finance, Fleet et Workforce.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, array<string, mixed>>
     */
    private function bookingOperations(array $doc): array
    {
        return array_filter(
            $this->operationsUnder($doc, self::BOOKING_PREFIXES),
            fn (string $name) => ! preg_match('#/admin/dashboard/(finance|vehicles|drivers)(/|$)#', $name),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Les opérations de Workforce : ses préfixes, moins la génération des paiements d'un
     * contrat agent, qui appartient à Finance.
     *
     * @param  array<string, mixed>  $doc
     * @return array<string, array<string, mixed>>
     */
    private function workforceOperations(array $doc): array
    {
        return array_filter(
            $this->operationsUnder($doc, self::WORKFORCE_PREFIXES),
            fn (string $name) => ! str_contains($name, '/payments/'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Le document, construit une fois par liste de domaines publiés : aucun test ne le change, et
     * chaque construction prend plusieurs secondes.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $documents = [];

    /** @return array<string, mixed> */
    private function openApiDocument(): array
    {
        $config = Scramble::getGeneratorConfig('default');

        // Aller-retour JSON : le document tel qu'un client le lit (objets vides compris).
        return self::$documents[implode(',', config('api-docs.domains'))] ??= json_decode(json_encode(app(Generator::class)->generate($config)->spec($config->openApiVersion())), true);
    }

    /**
     * @param  array<string, mixed>  $doc
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function resolve(array $doc, array $schema): array
    {
        while (isset($schema['$ref'])) {
            $name = substr($schema['$ref'], strlen('#/components/schemas/'));
            $schema = $doc['components']['schemas'][$name];
        }

        return $schema;
    }
}
