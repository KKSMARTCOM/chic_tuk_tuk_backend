<?php

namespace Tests\Feature\Content;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 5 routes du glossaire ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/content-responses`, statut
 * compris. Trois termes posés le jeudi 2026-12-10 à 08:00 : « Solde dû » et « Échéance » visibles,
 * « avance » masqué.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class ContentResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'content-responses';

    private string $adminToken;

    private string $ownerToken;

    private GlossaryTerm $solde;

    private GlossaryTerm $echeance;

    private GlossaryTerm $avance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 08:00:00');
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        GlossaryTerm::query()->delete();

        $admin = $this->account(Profil::Admin, 'awa@chictuktuk.com', '+22990000001');
        $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-business-settings', 'guard_name' => 'web']));
        $owner = $this->account(Profil::Owner, 'paul@chictuktuk.com', '+22990000002');
        $owner->givePermissionTo(Permission::firstOrCreate(['name' => 'view-own-contracts', 'guard_name' => 'web']));
        $this->adminToken = $this->login('awa@chictuktuk.com');
        $this->ownerToken = $this->login('paul@chictuktuk.com');

        $this->solde = GlossaryTerm::create([
            'term' => 'Solde dû',
            'definition' => "Ce qui reste à verser.\n\n**Solde dû = Total recettes − Charges**\n\nVoir [le contrat](https://chictuktuk.com/contrat).",
            'is_visible' => true,
        ]);
        $this->echeance = GlossaryTerm::create(['term' => 'Échéance', 'definition' => 'La date du versement.', 'is_visible' => true]);
        $this->avance = GlossaryTerm::create(['term' => 'avance', 'definition' => 'Une somme versée *avant* le premier mois.', 'is_visible' => false]);
    }

    public function test_admin(): void
    {
        $this->snapshot(self::DIR, 'admin-show', $this->as($this->adminToken)->getJson('/api/v1/admin/glossary'));
        $this->snapshot(self::DIR, 'admin-store', $this->as($this->adminToken)->postJson('/api/v1/admin/glossary/terms', [
            'term' => '  Brut  ', 'definition' => 'Les recettes avant les charges.',
        ]));
        $this->snapshot(self::DIR, 'admin-update-definition', $this->as($this->adminToken)->patchJson("/api/v1/admin/glossary/terms/{$this->solde->id}", [
            'definition' => 'Ce qui reste à verser au propriétaire.',
        ]));
        $this->snapshot(self::DIR, 'admin-update-visibility', $this->as($this->adminToken)->patchJson("/api/v1/admin/glossary/terms/{$this->avance->id}", [
            'is_visible' => true,
        ]));
        $this->snapshot(self::DIR, 'admin-update-rename', $this->as($this->adminToken)->patchJson("/api/v1/admin/glossary/terms/{$this->solde->id}", [
            'term' => 'Solde Du',
        ]));
        $this->snapshot(self::DIR, 'admin-destroy', $this->as($this->adminToken)->deleteJson("/api/v1/admin/glossary/terms/{$this->echeance->id}"));
    }

    public function test_proprietaire(): void
    {
        $this->snapshot(self::DIR, 'owner-index', $this->as($this->ownerToken)->getJson('/api/v1/owner/glossary'));
    }

    public function test_refus(): void
    {
        $unknown = (string) Str::uuid();

        $this->snapshot(self::DIR, 'refus-store-vide', $this->as($this->adminToken)->postJson('/api/v1/admin/glossary/terms', []));
        $this->snapshot(self::DIR, 'refus-store-doublon', $this->as($this->adminToken)->postJson('/api/v1/admin/glossary/terms', [
            'term' => ' solde DU ', 'definition' => 'D',
        ]));
        $this->snapshot(self::DIR, 'refus-update-inconnu', $this->as($this->adminToken)->patchJson("/api/v1/admin/glossary/terms/{$unknown}", [
            'term' => '', 'definition' => 42,
        ]));
        $this->snapshot(self::DIR, 'refus-destroy-inconnu', $this->as($this->adminToken)->deleteJson("/api/v1/admin/glossary/terms/{$unknown}"));
    }

    public function test_panne_proprietaire(): void
    {
        Schema::drop('glossary_terms');

        $this->as($this->ownerToken)->getJson('/api/v1/owner/glossary')
            ->assertStatus(500)
            ->assertJsonPath('code', 'OWNER_GLOSSARY_READ_FAILED')
            ->assertJsonPath('message', 'Le glossaire n\'a pas pu être chargé. Réessayez.');
    }

    /** À part : sous PostgreSQL, la première erreur SQL interrompt la transaction du test. */
    public function test_panne_admin(): void
    {
        Schema::drop('glossary_terms');

        $this->as($this->adminToken)->getJson('/api/v1/admin/glossary')
            ->assertStatus(500)
            ->assertJsonPath('code', 'ADMIN_GLOSSARY_WRITE_FAILED')
            ->assertJsonPath('message', 'Le glossaire n\'a pas pu être enregistré. Réessayez.');
    }

    private function account(Profil $profil, string $email, string $phone): User
    {
        return User::factory()->profil($profil)->create([
            'name' => 'Compte '.$email, 'email' => $email, 'phone' => $phone, 'adresse' => 'Cotonou',
            'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
    }

    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
