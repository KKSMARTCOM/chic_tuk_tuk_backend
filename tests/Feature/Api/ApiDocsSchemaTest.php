<?php

namespace Tests\Feature\Api;

use App\Domains\Identity\Application\Data\AdminRoleFormData;
use App\Domains\Identity\Application\Data\UserData;
use App\Domains\Identity\Domain\Models\User;
use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La doc ne ment pas (2026-12) : le schéma documenté porte les clés que l'API sert
 * vraiment — snake_case compris. C'est aussi le critère qui a choisi l'extension
 * laravel-data de Scramble.
 */
class ApiDocsSchemaTest extends TestCase
{
    use RefreshDatabase;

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
        $doc = $this->openApiDocument();
        $routes = [
            'login' => ['post', '/auth/login'], 'me' => ['get', '/auth/me'], 'profile' => ['patch', '/auth/profile'],
            'sessions' => ['get', '/auth/sessions'], 'forgot-known' => ['post', '/auth/password/forgot'],
            'users-index' => ['get', '/admin/users'], 'users-store' => ['post', '/admin/users'],
            'users-update' => ['put', '/admin/users/{userId}'], 'users-status' => ['post', '/admin/users/{userId}/status'],
            'users-password' => ['post', '/admin/users/{userId}/password'], 'roles-index' => ['get', '/admin/roles'],
            'roles-show' => ['get', '/admin/roles/{roleId}'], 'roles-store' => ['post', '/admin/roles'],
            'roles-update' => ['put', '/admin/roles/{roleId}'], 'permissions' => ['get', '/admin/permissions'],
        ];

        foreach ($routes as $snapshot => [$method, $path]) {
            $served = json_decode((string) file_get_contents(base_path("tests/Fixtures/identity-responses/{$snapshot}.json")), true);
            $operation = $doc['paths'][$path][$method] ?? null;
            $this->assertNotNull($operation, "{$method} {$path} absent de la doc");

            $response = $operation['responses'][(string) $served['status']] ?? null;
            $this->assertNotNull($response, "{$snapshot} : statut {$served['status']} non documenté");
            $schema = $this->resolve($doc, $response['content']['application/json']['schema']);

            if (array_is_list($served['body'])) {
                $this->assertSame('array', $schema['type'], $snapshot);
                $this->assertEqualsCanonicalizing(array_keys($served['body'][0]), array_keys($this->resolve($doc, $schema['items'])['properties']), $snapshot);
            } else {
                $this->assertEqualsCanonicalizing(array_keys($served['body']), array_keys($schema['properties'] ?? []), $snapshot);
            }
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

    /** @return array<string, mixed> */
    private function openApiDocument(): array
    {
        $config = Scramble::getGeneratorConfig('default');

        // Aller-retour JSON : le document tel qu'un client le lit (objets vides compris).
        return json_decode(json_encode(app(Generator::class)->generate($config)->spec($config->openApiVersion())), true);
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
