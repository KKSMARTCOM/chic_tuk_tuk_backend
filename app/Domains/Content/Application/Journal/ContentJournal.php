<?php

namespace App\Domains\Content\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Content\Domain\Models\GlossaryTerm;

/**
 * Les traces du glossaire des propriétaires (2026-10-30), jamais le texte d'une définition.
 * Sorties mot pour mot de `ActivityJournal`, qui garde la plomberie (`record()`).
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie.
 */
final class ContentJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    public function glossaryTermCreated(GlossaryTerm $term): void
    {
        $this->journal->record(ActivityEvent::GlossaryTermCreated, $term, "a ajouté le terme « {$term->term} » au glossaire");
    }

    public function glossaryTermUpdated(GlossaryTerm $term): void
    {
        $this->journal->record(ActivityEvent::GlossaryTermUpdated, $term, "a modifié le terme « {$term->term} » du glossaire");
    }

    public function glossaryTermVisibility(GlossaryTerm $term): void
    {
        $this->journal->record($term->is_visible ? ActivityEvent::GlossaryTermShown : ActivityEvent::GlossaryTermHidden, $term,
            ($term->is_visible ? 'a montré' : 'a masqué')." le terme « {$term->term} » aux propriétaires");
    }

    public function glossaryTermDeleted(string $term): void
    {
        $this->journal->record(ActivityEvent::GlossaryTermDeleted, null, "a supprimé le terme « {$term} » du glossaire");
    }
}
