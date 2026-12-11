<?php

namespace Tests\Feature\Identity;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Domains\Identity\Domain\Models\Role;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Les traces d'Identity (2026-12) : sorties du journal commun, mêmes phrases qu'avant.
 */
class IdentityJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_d_identity_ecrit_les_memes_phrases(): void
    {
        $role = Role::create(['name' => 'essai', 'label' => 'Essai', 'guard_name' => 'web']);

        app(IdentityJournal::class)->roleCreated($role);

        $entry = Activity::query()->sole();
        $this->assertSame(ActivityEvent::RoleCreated->value, $entry->event);
        $this->assertSame('a créé le rôle « Essai »', $entry->description);
    }

    public function test_le_libelle_d_un_compte_nomme_son_profil(): void
    {
        $agent = User::factory()->create(['profil' => 'driver', 'name' => 'Koffi Mensah']);

        $this->assertSame('agent de Koffi Mensah', app(IdentityJournal::class)->accountLabel($agent));
    }
}
