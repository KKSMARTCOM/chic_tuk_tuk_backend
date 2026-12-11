<?php

namespace Tests\Feature\Content;

use App\Domains\Content\Application\Actions\ListOwnerGlossary;
use App\Domains\Content\Application\Data\OwnerGlossaryTermData;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Le glossaire du propriétaire, lu par une action derrière la garde partagée (2026-12). */
class ListOwnerGlossaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        GlossaryTerm::query()->delete();
    }

    public function test_seuls_les_termes_visibles_par_ordre_alphabetique(): void
    {
        GlossaryTerm::create(['term' => 'Solde dû', 'definition' => 'S', 'is_visible' => true]);
        GlossaryTerm::create(['term' => 'Échéance', 'definition' => 'E', 'is_visible' => true]);
        GlossaryTerm::create(['term' => 'avance', 'definition' => 'A', 'is_visible' => false]);

        $terms = app(ListOwnerGlossary::class)();

        $this->assertContainsOnlyInstancesOf(OwnerGlossaryTermData::class, $terms);
        $this->assertSame(['Échéance', 'Solde dû'], array_map(fn (OwnerGlossaryTermData $t) => $t->term, $terms));
        $this->assertArrayNotHasKey('definition', $terms[0]->toArray());
    }

    public function test_une_panne_garde_son_code_et_son_journal(): void
    {
        $user = User::factory()->profil(Profil::Owner)->create(['password' => Hash::make('bon-mot-de-passe')]);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-own-contracts', 'guard_name' => 'web']));
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
        Auth::forgetGuards();
        Log::spy();
        Schema::drop('glossary_terms');

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/owner/glossary')
            ->assertStatus(500)
            ->assertJsonPath('code', 'OWNER_GLOSSARY_READ_FAILED');
        Log::shouldHaveReceived('error')->withArgs(fn (string $message) => str_starts_with($message, 'Erreur lors de la lecture du glossaire : '))->once();
    }
}
