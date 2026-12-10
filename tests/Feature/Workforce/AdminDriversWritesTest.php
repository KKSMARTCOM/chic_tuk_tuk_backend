<?php

namespace Tests\Feature\Workforce;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Les quatre actions du dossier agent — ex-Admin\DriverController
 * (toggleAvailability, toggleStatus, updatePassword, destroy).
 */
class AdminDriversWritesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: string} */
    private function connecter(Profil $profil, array $permissions): array
    {
        $user = User::factory()->profil($profil)->create(['password' => Hash::make('bon-mot-de-passe')]);

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'bon-mot-de-passe',
        ])->json('token');

        return [$user, $token];
    }

    /** Voir NotificationsApiTest : le garde mémorise l'utilisateur entre deux requêtes. */
    private function entete(string $token): self
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    // ----- Disponibilité : plus de bascule manuelle (2026-10-21) ----------

    public function test_la_disponibilite_ne_se_bascule_plus_a_la_main(): void
    {
        $driver = Driver::factory()->create(['is_available' => true]);
        [, $token] = $this->connecter(Profil::Admin, ['edit-drivers', 'manage-driver-accounts']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/toggle-availability", ['is_available' => false])
            ->assertNotFound();

        $this->assertTrue($driver->refresh()->is_available);
    }

    // ----- Statut du compte : l'administrateur seul (2026-10-21) ---------

    public function test_manage_driver_accounts_bascule_le_statut_du_compte(): void
    {
        $driver = Driver::factory()->create();
        $driver->user->update(['is_active' => true]);
        [, $token] = $this->connecter(Profil::Admin, ['manage-driver-accounts']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/toggle-status", ['is_active' => false])
            ->assertOk();

        $this->assertFalse($driver->user->refresh()->is_active);
    }

    public function test_edit_drivers_ne_suffit_plus_pour_le_statut_du_compte(): void
    {
        $driver = Driver::factory()->create();
        $driver->user->update(['is_active' => false]);
        [, $token] = $this->connecter(Profil::Admin, ['edit-drivers']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/toggle-status", ['is_active' => true])
            ->assertForbidden();

        $this->assertFalse($driver->user->refresh()->is_active);
    }

    public function test_le_compte_d_un_agent_sous_contrat_ne_se_ferme_pas(): void
    {
        $driver = Driver::factory()->create();
        \App\Domains\Workforce\Domain\Models\DriverContract::factory()->create(['driver_id' => $driver->id]);
        [, $token] = $this->connecter(Profil::Admin, ['manage-driver-accounts']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/toggle-status", ['is_active' => false])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DRIVER_ACCOUNT_IN_SERVICE');

        $this->assertTrue((bool) $driver->user->refresh()->is_active);
    }

    // ----- Mot de passe ------------------------------------------------------------

    public function test_edit_drivers_reinitialise_le_mot_de_passe(): void
    {
        $driver = Driver::factory()->create();
        [, $token] = $this->connecter(Profil::Admin, ['edit-drivers']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/password", [
                'password' => 'NouveauMdp2026!',
                'password_confirmation' => 'NouveauMdp2026!',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('NouveauMdp2026!', $driver->user->refresh()->password));
    }

    public function test_une_confirmation_differente_est_refusee(): void
    {
        $driver = Driver::factory()->create();
        [, $token] = $this->connecter(Profil::Admin, ['edit-drivers']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/password", [
                'password' => 'NouveauMdp2026!',
                'password_confirmation' => 'Autre2026!',
            ])
            ->assertUnprocessable();
    }

    public function test_un_mot_de_passe_sans_caractere_special_est_refuse(): void
    {
        $driver = Driver::factory()->create();
        [, $token] = $this->connecter(Profil::Admin, ['edit-drivers']);

        $this->entete($token)
            ->postJson("/api/v1/admin/drivers/{$driver->id}/password", [
                'password' => 'NouveauMdp2026',
                'password_confirmation' => 'NouveauMdp2026',
            ])
            ->assertUnprocessable();
    }

    // ----- Suppression --------------------------------------------------------------

    public function test_delete_drivers_supprime_un_agent(): void
    {
        $driver = Driver::factory()->create();
        [, $token] = $this->connecter(Profil::Admin, ['delete-drivers']);

        $this->entete($token)
            ->deleteJson("/api/v1/admin/drivers/{$driver->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('drivers', ['id' => $driver->id]);
    }

    public function test_sans_delete_drivers_la_suppression_est_refusee(): void
    {
        $driver = Driver::factory()->create();
        [, $token] = $this->connecter(Profil::Admin, ['view-drivers']);

        $this->entete($token)
            ->deleteJson("/api/v1/admin/drivers/{$driver->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
    }

    /**
     * ⚠️ Reprend la règle du Blade, jamais transposée dans une Data ou une validation
     * visible ailleurs : un agent avec une course confirmée ou en cours ne se supprime
     * pas. La supprimer laisserait la course orpheline de son agent.
     */
    public function test_un_agent_avec_une_course_en_cours_nest_pas_supprimable(): void
    {
        $driver = Driver::factory()->create();
        Booking::factory()->confirmed($driver)->create();
        [, $token] = $this->connecter(Profil::Admin, ['delete-drivers']);

        $this->entete($token)
            ->deleteJson("/api/v1/admin/drivers/{$driver->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'DRIVER_NOT_DELETABLE');

        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
    }
}
