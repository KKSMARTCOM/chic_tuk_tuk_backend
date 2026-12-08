<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

/**
 * La doc nomme chaque schéma par le nom court de sa classe `Data` : deux domaines qui
 * partagent un nom se marchent dessus, et la doc de l'une des deux routes ment.
 */
class DataNamesTest extends TestCase
{
    public function test_deux_domaines_ne_partagent_pas_un_nom_de_data(): void
    {
        $files = [
            ...(glob(app_path('Domains/*/Application/Data/*.php')) ?: []),
            ...(glob(app_path('Shared/Data/*.php')) ?: []),
        ];

        $byName = [];
        foreach ($files as $file) {
            $byName[basename($file, '.php')][] = str_replace(base_path().'/', '', $file);
        }
        $duplicates = array_filter($byName, fn (array $paths) => count($paths) > 1);

        $this->assertSame([], $duplicates, 'noms de Data partagés : '.json_encode($duplicates, JSON_UNESCAPED_SLASHES));
    }
}
