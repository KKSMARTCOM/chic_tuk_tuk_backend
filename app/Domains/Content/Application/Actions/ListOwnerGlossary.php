<?php

namespace App\Domains\Content\Application\Actions;

use App\Domains\Content\Application\Data\OwnerGlossaryTermData;
use App\Domains\Content\Domain\Models\GlossaryTerm;

/** Le glossaire du propriétaire : les seuls termes visibles, par ordre alphabétique sans casse ni accents. */
final class ListOwnerGlossary
{
    /** @return list<OwnerGlossaryTermData> */
    public function __invoke(): array
    {
        return GlossaryTerm::where('is_visible', true)->orderBy('term_key')->get()
            ->map(fn (GlossaryTerm $t) => OwnerGlossaryTermData::fromModel($t))->all();
    }
}
