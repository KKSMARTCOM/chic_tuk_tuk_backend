<?php

namespace App\Domains\Content\Application\Actions;

use App\Domains\Content\Domain\Models\GlossaryTerm;

/** Modifie un terme avec les seuls champs envoyés, et dit ce qui a changé pour la trace. */
final class UpdateGlossaryTerm
{
    /**
     * @param  array<string, mixed>  $data  champs validés
     * @return array{content: bool, visibility: bool}
     */
    public function __invoke(GlossaryTerm $term, array $data): array
    {
        $term->fill($data);
        $changes = ['content' => $term->isDirty(['term', 'definition']), 'visibility' => $term->isDirty('is_visible')];
        $term->save();

        return $changes;
    }
}
