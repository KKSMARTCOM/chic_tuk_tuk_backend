<?php

namespace Tests\Feature\Database;

use Tests\TestCase;

/**
 * Une migration jouée ne se réécrit pas (2026-12) : le déplacement des modèles d'Identity
 * avait remplacé, dans la réécriture des types polymorphes du 2026-09-15, les FQCN
 * HISTORIQUES qu'elle cherche en base. Rejouée sur une base ancienne, elle n'aurait plus
 * converti les rôles, permissions et jetons en alias.
 */
class HistoricalMorphMigrationTest extends TestCase
{
    public function test_la_reecriture_des_types_polymorphes_cherche_les_classes_historiques(): void
    {
        $migration = require database_path('migrations/2026_09_15_100000_rewrite_morph_types_to_aliases.php');
        $aliases = (fn () => $this->aliases)->call($migration);

        $this->assertSame('user', $aliases['App\Models\User'] ?? null);
        $this->assertSame('role', $aliases['App\Models\Role'] ?? null);
        $this->assertSame('permission', $aliases['App\Models\Permission'] ?? null);
        $this->assertSame([], array_values(array_filter(array_keys($aliases), fn (string $class) => ! str_starts_with($class, 'App\Models\\'))));
    }
}
