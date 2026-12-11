<?php

namespace Tests\Feature\Content;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Content\Application\Journal\ContentJournal;
use App\Domains\Content\Domain\Models\GlossaryTerm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Les traces du glossaire, sorties du journal commun, écrivent les mêmes lignes (2026-12). */
class ContentJournalTest extends TestCase
{
    use RefreshDatabase;

    private function line(ActivityEvent $event): Activity
    {
        return Activity::query()->where('event', $event->value)->sole();
    }

    public function test_le_journal_du_glossaire_ecrit_les_memes_lignes(): void
    {
        GlossaryTerm::query()->delete();
        $journal = app(ContentJournal::class);
        $term = GlossaryTerm::create(['term' => 'Solde dû', 'definition' => 'Définition secrète', 'is_visible' => true]);

        $journal->glossaryTermCreated($term);
        $journal->glossaryTermUpdated($term);
        $journal->glossaryTermVisibility($term);
        $term->update(['is_visible' => false]);
        $journal->glossaryTermVisibility($term);
        $journal->glossaryTermDeleted('Solde dû');

        $expected = [
            [ActivityEvent::GlossaryTermCreated, 'settings.glossary_term_created', 'a ajouté le terme « Solde dû » au glossaire', $term->id],
            [ActivityEvent::GlossaryTermUpdated, 'settings.glossary_term_updated', 'a modifié le terme « Solde dû » du glossaire', $term->id],
            [ActivityEvent::GlossaryTermShown, 'settings.glossary_term_shown', 'a montré le terme « Solde dû » aux propriétaires', $term->id],
            [ActivityEvent::GlossaryTermHidden, 'settings.glossary_term_hidden', 'a masqué le terme « Solde dû » aux propriétaires', $term->id],
            [ActivityEvent::GlossaryTermDeleted, 'settings.glossary_term_deleted', 'a supprimé le terme « Solde dû » du glossaire', null],
        ];
        foreach ($expected as [$event, $code, $description, $subject]) {
            $line = $this->line($event);
            $this->assertSame($code, $line->event);
            $this->assertSame($description, $line->description);
            $this->assertSame($subject, $line->subject_id);
        }
        $this->assertSame(0, Activity::query()->where('description', 'like', '%secrète%')
            ->orWhere('properties', 'like', '%secrète%')->count());
    }

    public function test_le_journal_commun_ne_garde_que_la_plomberie(): void
    {
        $methods = array_values(array_filter(get_class_methods(ActivityJournal::class), fn (string $m) => ! str_starts_with($m, '__')));
        sort($methods);

        $this->assertSame(['changes', 'money', 'record'], $methods);
    }
}
