<?php

namespace Tests\Feature\Architecture;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Shared\Http\Middleware\CheckPermission;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Les fourre-tout d'avant le rangement (2026-12) ne reviennent pas : chaque classe vit dans son
 * domaine, ou dans `app/Shared` quand tous la partagent.
 */
class NoCatchAllFoldersTest extends TestCase
{
    public function test_les_fourre_tout_ont_disparu(): void
    {
        foreach (['Models', 'Traits', 'Http', 'Consts', 'Helpers', 'Services'] as $folder) {
            $this->assertFalse(is_dir(app_path($folder)), "app/{$folder} existe encore");
        }
    }

    public function test_aucun_fichier_ne_cite_un_ancien_emplacement(): void
    {
        $files = Finder::create()->files()->name('*.php')
            ->in(array_map('base_path', ['app', 'bootstrap', 'routes', 'config', 'database/factories', 'database/seeders', 'tests']))
            ->notName(['NoCatchAllFoldersTest.php', 'HistoricalMorphMigrationTest.php']);

        $offenders = [];
        foreach ($files as $file) {
            $source = $file->getContents();
            foreach (['App\\Traits\\', 'App\\Http\\', 'App\\Domains\\Audit\\Domain\\ActivityEvent;'] as $old) {
                if (str_contains($source, $old)) {
                    $offenders[] = $file->getRelativePathname().' : '.$old;
                }
            }
        }

        $this->assertSame([], $offenders);
    }

    public function test_le_catalogue_des_evenements_n_a_pas_bouge(): void
    {
        $this->assertSame('Terme du glossaire ajouté', ActivityEvent::from('settings.glossary_term_created')->label());
        $this->assertCount(120, ActivityEvent::cases());
    }

    public function test_l_alias_permission_mene_au_middleware_partage(): void
    {
        $this->assertSame(CheckPermission::class, app('router')->getMiddleware()['permission']);
    }
}
