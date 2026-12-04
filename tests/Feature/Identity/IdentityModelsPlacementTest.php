<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Domain\Models\Permission;
use App\Domains\Identity\Domain\Models\Role;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Les modèles d'Identity vivent dans leur domaine (2026-12) — et la base, qui stocke des
 * alias de morph map, n'en voit rien.
 */
class IdentityModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_modeles_d_identity_vivent_dans_leur_domaine(): void
    {
        foreach (['User', 'Role', 'Permission'] as $model) {
            $this->assertTrue(class_exists("App\\Domains\\Identity\\Domain\\Models\\{$model}"), $model);
            $this->assertFileDoesNotExist(app_path("Models/{$model}.php"));
        }
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('user', (new User)->getMorphClass());
        $this->assertSame('role', (new Role)->getMorphClass());
        $this->assertSame('permission', (new Permission)->getMorphClass());
    }

    public function test_la_fabrique_et_la_configuration_suivent(): void
    {
        $this->assertInstanceOf(User::class, User::factory()->create());
        $this->assertSame(User::class, config('auth.providers.users.model'));
        $this->assertSame(Role::class, config('permission.models.role'));
        $this->assertSame(Permission::class, config('permission.models.permission'));
        $this->assertSame(Role::class, app(PermissionRegistrar::class)->getRoleClass());
    }
}
