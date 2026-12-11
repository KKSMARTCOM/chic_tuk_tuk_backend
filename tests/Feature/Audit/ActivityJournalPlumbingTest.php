<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * La plomberie du journal (2026-12) : chaque domaine écrit ses traces par `record()`.
 */
class ActivityJournalPlumbingTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_plomberie_ecrit_une_ligne_au_nom_du_systeme(): void
    {
        app(ActivityJournal::class)->record(ActivityEvent::RoleCreated, null, 'a fait un essai');

        $entry = Activity::query()->sole();
        $this->assertSame('account.role_created', $entry->event);
        $this->assertSame('a fait un essai', $entry->description);
        $this->assertSame('Système', $entry->properties['actor']);
    }

    public function test_les_aides_de_mise_en_forme_sont_partagees(): void
    {
        $journal = app(ActivityJournal::class);

        $this->assertSame('12 500 FCFA', str_replace("\u{202F}", ' ', $journal->money(12500)));
        $this->assertSame(['changes' => ['a' => ['from' => 1, 'to' => 2]]], $journal->changes(['a' => 1, 'b' => 3], ['a' => 2, 'b' => 3]));
    }
}
