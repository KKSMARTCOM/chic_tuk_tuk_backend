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

    /** @return array<string, mixed> */
    private function openApiDocument(): array
    {
        $config = Scramble::getGeneratorConfig('default');

        return app(Generator::class)->generate($config)->spec($config->openApiVersion());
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
