<?php

namespace Tests\Feature\Api;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L'accès à la doc OpenAPI (2026-12) : HTTP Basic, 404 sans identifiants configurés, et
 * seuls les domaines publiés.
 */
class ApiDocsAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_identifiants_configures_la_doc_n_existe_pas(): void
    {
        foreach ([null, ''] as $empty) {
            config(['api-docs.user' => $empty, 'api-docs.password' => $empty]);

            $this->get('/docs/api', $this->basic('a', 'b'))->assertNotFound();
            $this->get('/docs/api.json', $this->basic('a', 'b'))->assertNotFound();
        }

        config(['api-docs.user' => 'a', 'api-docs.password' => '']);
        $this->get('/docs/api.json', $this->basic('a', ''))->assertNotFound();
    }

    public function test_de_mauvais_identifiants_sont_refuses(): void
    {
        config(['api-docs.user' => 'doc', 'api-docs.password' => 'secret']);

        $this->get('/docs/api.json', $this->basic('doc', 'faux'))
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
        $this->get('/docs/api')->assertUnauthorized();
    }

    public function test_les_bons_identifiants_ouvrent_la_doc(): void
    {
        config(['api-docs.user' => 'doc', 'api-docs.password' => 'secret']);

        $this->get('/docs/api', $this->basic('doc', 'secret'))->assertOk();
        $json = $this->get('/docs/api.json', $this->basic('doc', 'secret'))->assertOk()->json();

        $this->assertArrayHasKey('openapi', $json);
        $this->assertSame('API Chic TukTuk', $json['info']['title']);
    }

    public function test_la_permission_de_la_route_est_documentee(): void
    {
        config(['api-docs.domains' => ['Identity']]);

        $this->assertStringContainsString('`view-users`', $this->openApiDocument()['paths']['/admin/users']['get']['description']);
    }

    public function test_les_routes_authentifiees_exigent_le_jeton_et_pas_la_connexion(): void
    {
        config(['api-docs.domains' => ['Identity']]);
        $doc = $this->openApiDocument();

        $this->assertSame('bearer', collect($doc['components']['securitySchemes'])->first()['scheme']);
        $this->assertSame([], $doc['paths']['/auth/login']['post']['security'] ?? null);
        $this->assertArrayNotHasKey('security', $doc['paths']['/auth/me']['get']);
    }

    public function test_un_domaine_non_publie_n_apparait_pas(): void
    {
        config(['api-docs.domains' => []]);
        $this->assertSame([], $this->openApiDocument()['paths'] ?? []);

        config(['api-docs.domains' => ['Identity']]);
        $paths = array_keys($this->openApiDocument()['paths']);
        $this->assertNotEmpty($paths);
        $this->assertSame([], array_values(array_filter($paths, fn (string $p) => str_starts_with($p, '/admin/bookings'))));
    }

    /** @return array<string, string> */
    private function basic(string $user, string $password): array
    {
        return ['Authorization' => 'Basic '.base64_encode("{$user}:{$password}")];
    }

    /** @return array<string, mixed> */
    private function openApiDocument(): array
    {
        $config = Scramble::getGeneratorConfig('default');

        return app(Generator::class)->generate($config)->spec($config->openApiVersion());
    }
}
