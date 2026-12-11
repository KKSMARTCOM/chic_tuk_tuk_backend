<?php

namespace App\Domains\Announcement\Application\Journal;

use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;

/**
 * Les traces des communiqués (2026-12). Sorties mot pour mot de `ActivityJournal`, qui garde
 * la plomberie (`record()`).
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie.
 */
final class AnnouncementJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    public function announcementSent(Announcement $announcement, int $recipients): void
    {
        $this->journal->record(ActivityEvent::AnnouncementSent, $announcement,
            "a envoyé le communiqué « {$announcement->title} » à {$recipients} destinataire(s)",
            ['recipients' => $recipients]);
    }

    /** Une relance des non-lus, ou d'une sélection (2026-11-04) ; le mot reste dans `properties`. */
    public function announcementReminded(Announcement $announcement, int $recipients, bool $selection = false, ?string $note = null): void
    {
        $who = $selection ? 'destinataire(s) choisi(s)' : 'non-lu(s)';
        $this->journal->record(ActivityEvent::AnnouncementReminded, $announcement,
            "a relancé {$recipients} {$who} du communiqué « {$announcement->title} »",
            ['recipients' => $recipients, 'selection' => $selection, 'note' => $note]);
    }

    public function announcementRecipientsAdded(Announcement $announcement, int $recipients): void
    {
        $this->journal->record(ActivityEvent::AnnouncementRecipientsAdded, $announcement,
            "a ajouté {$recipients} destinataire(s) au communiqué « {$announcement->title} »",
            ['recipients' => $recipients]);
    }

    /** Sur le NOUVEAU brouillon, l'original dans `properties` (2026-11-04). */
    public function announcementDuplicated(Announcement $draft, Announcement $original): void
    {
        $this->journal->record(ActivityEvent::AnnouncementDuplicated, $draft,
            "a dupliqué le communiqué « {$original->title} »",
            ['original_id' => $original->id]);
    }

    public function announcementWithdrawn(Announcement $announcement): void
    {
        $this->journal->record(ActivityEvent::AnnouncementWithdrawn, $announcement,
            "a retiré le communiqué « {$announcement->title} »");
    }

    public function announcementDeleted(string $title): void
    {
        $this->journal->record(ActivityEvent::AnnouncementDeleted, null,
            "a supprimé le brouillon de communiqué « {$title} »");
    }
}
