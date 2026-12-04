<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Le document OpenAPI exporté (2026-12), que le développeur externe importe sans accès au
 * serveur, ne prend pas de retard sur le code — comme les types TypeScript.
 */
class ExportedOpenApiTest extends TestCase
{
    public function test_le_document_exporte_est_a_jour(): void
    {
        $committed = base_path('docs/openapi.json');
        $fresh = tempnam(sys_get_temp_dir(), 'openapi').'.json';

        Artisan::call('scramble:export', ['--path' => $fresh]);

        $this->assertFileExists($committed);
        $this->assertSame(
            json_decode((string) file_get_contents($fresh), true),
            json_decode((string) file_get_contents($committed), true),
            'docs/openapi.json est périmé : lancer `php artisan scramble:export --path=docs/openapi.json`.',
        );

        @unlink($fresh);
    }
}
