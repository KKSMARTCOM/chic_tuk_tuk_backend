<?php

namespace Tests\Feature\Identity;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\Role;
use App\Domains\Identity\Domain\Models\User;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des routes d'Identity ne bouge pas d'un octet (2026-12, spec §7 critère 5).
 *
 * Instantanés pris sur le code d'AVANT le passage des contrôleurs aux `Data` :
 * `tests/Fixtures/identity-responses/*.json`, statut compris. Les valeurs qui changent à
 * chaque exécution (identifiants, jetons, dates) sont remplacées par un repère ; tout le
 * reste — clés, casse, nulls, ordre des listes — est comparé tel quel.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class IdentityResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private User $admin;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();

        $this->admin = User::factory()->profil(Profil::Admin)->create([
            'name' => 'Awa Admin', 'email' => 'awa@chictuktuk.com', 'phone' => '+22990000001',
            'adresse' => 'Cotonou', 'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        $this->token = $this->withHeader('User-Agent', 'Navigateur A')
            ->postJson('/api/v1/auth/login', ['email' => 'awa@chictuktuk.com', 'password' => 'Bon-mot-de-passe1!'])
            ->json('token');
        $this->withHeader('User-Agent', 'Navigateur B')
            ->postJson('/api/v1/auth/login', ['email' => 'awa@chictuktuk.com', 'password' => 'Bon-mot-de-passe1!']);
    }

    public function test_connexion(): void
    {
        $this->snapshot('identity-responses', 'login', $this->withHeader('User-Agent', 'Navigateur C')
            ->postJson('/api/v1/auth/login', ['email' => 'awa@chictuktuk.com', 'password' => 'Bon-mot-de-passe1!']));
    }

    public function test_profil_courant_et_sa_modification(): void
    {
        $this->snapshot('identity-responses', 'me', $this->auth()->getJson('/api/v1/auth/me'));
        $this->snapshot('identity-responses', 'profile', $this->auth()->patchJson('/api/v1/auth/profile', [
            'name' => 'Awa Admin', 'phone' => '+22990000002', 'adresse' => 'Porto-Novo',
        ]));
    }

    public function test_appareils(): void
    {
        // Les deux connexions tombent dans la même seconde : sans écart, l'ordre « la plus
        // récemment active d'abord » serait une égalité, tranchée au hasard par la base.
        $this->travel(1)->minutes();

        $this->snapshot('identity-responses', 'sessions', $this->auth()->withHeader('User-Agent', 'Navigateur A')->getJson('/api/v1/auth/sessions'));
    }

    public function test_mot_de_passe_oublie(): void
    {
        $this->snapshot('identity-responses', 'forgot-known', $this->postJson('/api/v1/auth/password/forgot', ['email' => 'awa@chictuktuk.com']));
        $this->snapshot('identity-responses', 'forgot-unknown', $this->postJson('/api/v1/auth/password/forgot', ['email' => 'personne@chictuktuk.com']));
    }

    public function test_administrateurs(): void
    {
        $this->snapshot('identity-responses', 'users-index', $this->auth()->getJson('/api/v1/admin/users'));

        $created = $this->auth()->postJson('/api/v1/admin/users', [
            'name' => 'Bio Lecteur', 'email' => 'bio@chictuktuk.com', 'phone' => '+22990000003', 'role' => 'utilisateur',
            'adresse' => null, 'is_active' => true, 'password' => 'Mot-de-passe1!', 'password_confirmation' => 'Mot-de-passe1!',
        ]);
        $this->snapshot('identity-responses', 'users-store', $created);
        $id = $created->json('id');

        $this->snapshot('identity-responses', 'users-update', $this->auth()->putJson("/api/v1/admin/users/{$id}", [
            'name' => 'Bio Lecteur', 'email' => 'bio@chictuktuk.com', 'phone' => '+22990000004', 'role' => 'utilisateur', 'adresse' => 'Abomey',
        ]));
        $this->snapshot('identity-responses', 'users-status', $this->auth()->postJson("/api/v1/admin/users/{$id}/status", ['is_active' => false]));
        $this->snapshot('identity-responses', 'users-password', $this->auth()->postJson("/api/v1/admin/users/{$id}/password", [
            'password' => 'Autre-mot1!', 'password_confirmation' => 'Autre-mot1!',
        ]));
        $this->auth()->deleteJson("/api/v1/admin/users/{$id}")->assertNoContent();
    }

    public function test_roles_et_permissions(): void
    {
        $this->snapshot('identity-responses', 'roles-index', $this->auth()->getJson('/api/v1/admin/roles'));
        $this->snapshot('identity-responses', 'permissions', $this->auth()->getJson('/api/v1/admin/permissions'));
        $this->snapshot('identity-responses', 'roles-show', $this->auth()->getJson('/api/v1/admin/roles/'.Role::where('name', 'utilisateur')->value('id')));

        $created = $this->auth()->postJson('/api/v1/admin/roles', [
            'label' => 'Contrôleur', 'description' => 'Relit les comptes.', 'permissions' => ['view-users'],
        ]);
        $this->snapshot('identity-responses', 'roles-store', $created);
        $id = $created->json('id');

        $this->snapshot('identity-responses', 'roles-update', $this->auth()->putJson("/api/v1/admin/roles/{$id}", [
            'label' => 'Contrôleur', 'description' => null, 'permissions' => ['view-users', 'view-roles'],
        ]));
        $this->auth()->deleteJson("/api/v1/admin/roles/{$id}")->assertNoContent();
    }

    public function test_les_routes_sans_corps_repondent_204(): void
    {
        $this->auth()->postJson('/api/v1/auth/password', [
            'current_password' => 'Bon-mot-de-passe1!', 'password' => 'Nouveau-mot1!', 'password_confirmation' => 'Nouveau-mot1!',
        ])->assertNoContent();
        $this->auth()->postJson('/api/v1/auth/logout-others')->assertNoContent();
        $this->auth()->postJson('/api/v1/auth/logout')->assertNoContent();
    }

    private function auth(): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token);
    }
}
