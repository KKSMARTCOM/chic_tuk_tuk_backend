<?php

namespace Tests\Feature\Announcement;

use App\Domains\Announcement\Application\Journal\AnnouncementJournal;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Les traces des communiqués, sorties du journal commun, écrivent les mêmes lignes (2026-12). */
class AnnouncementJournalTest extends TestCase
{
    use RefreshDatabase;

    private function line(ActivityEvent $event): Activity
    {
        return Activity::query()->where('event', $event->value)->sole();
    }

    public function test_le_journal_des_communiques_ecrit_les_memes_lignes(): void
    {
        $journal = app(AnnouncementJournal::class);
        $sent = Announcement::factory()->sent()->create(['title' => 'Casque']);
        $draft = Announcement::factory()->create(['title' => 'Casque (copie)']);

        $journal->announcementSent($sent, 4);
        $journal->announcementReminded($sent, 2);
        $journal->announcementRecipientsAdded($sent, 1);
        $journal->announcementDuplicated($draft, $sent);
        $journal->announcementWithdrawn($sent);
        $journal->announcementDeleted('Vieux brouillon');

        $line = $this->line(ActivityEvent::AnnouncementSent);
        $this->assertSame('a envoyé le communiqué « Casque » à 4 destinataire(s)', $line->description);
        $this->assertSame(4, $line->properties['recipients']);
        $this->assertSame($sent->id, $line->subject_id);

        $line = $this->line(ActivityEvent::AnnouncementReminded);
        $this->assertSame('a relancé 2 non-lu(s) du communiqué « Casque »', $line->description);
        $this->assertFalse($line->properties['selection']);
        $this->assertFalse($line->properties->has('note'), 'un mot absent n\'est pas écrit');

        $this->assertSame('a ajouté 1 destinataire(s) au communiqué « Casque »',
            $this->line(ActivityEvent::AnnouncementRecipientsAdded)->description);

        $line = $this->line(ActivityEvent::AnnouncementDuplicated);
        $this->assertSame('a dupliqué le communiqué « Casque »', $line->description);
        $this->assertSame($draft->id, $line->subject_id);
        $this->assertSame($sent->id, $line->properties['original_id']);

        $this->assertSame('a retiré le communiqué « Casque »', $this->line(ActivityEvent::AnnouncementWithdrawn)->description);

        $line = $this->line(ActivityEvent::AnnouncementDeleted);
        $this->assertSame('a supprimé le brouillon de communiqué « Vieux brouillon »', $line->description);
        $this->assertNull($line->subject_id);
    }

    public function test_une_relance_choisie_garde_son_mot(): void
    {
        $sent = Announcement::factory()->sent()->create(['title' => 'Casque']);

        app(AnnouncementJournal::class)->announcementReminded($sent, 1, true, 'Avant lundi.');

        $line = $this->line(ActivityEvent::AnnouncementReminded);
        $this->assertSame('a relancé 1 destinataire(s) choisi(s) du communiqué « Casque »', $line->description);
        $this->assertTrue($line->properties['selection']);
        $this->assertSame('Avant lundi.', $line->properties['note']);
    }

    public function test_le_journal_commun_ne_porte_plus_les_communiques(): void
    {
        foreach (['announcementSent', 'announcementReminded', 'announcementRecipientsAdded', 'announcementDuplicated', 'announcementWithdrawn', 'announcementDeleted'] as $method) {
            $this->assertFalse(method_exists(ActivityJournal::class, $method), $method);
        }
    }
}
