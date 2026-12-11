<?php

namespace App\Domains\Content\Application\Actions;

use App\Domains\Content\Domain\Models\GlossaryTerm;

/** Supprime un terme du glossaire ; rend son texte pour la trace. */
final class DeleteGlossaryTerm
{
    public function __invoke(GlossaryTerm $term): string
    {
        $term->delete();

        return $term->term;
    }
}
