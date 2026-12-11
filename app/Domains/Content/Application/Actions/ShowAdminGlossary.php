<?php

namespace App\Domains\Content\Application\Actions;

use App\Domains\Content\Application\Data\AdminGlossaryData;
use App\Domains\Content\Application\Data\AdminGlossaryTermData;
use App\Domains\Content\Domain\Models\GlossaryTerm;

/** Le glossaire entier, par ordre alphabétique sans casse ni accents, rendu par chaque route d'administration. */
final class ShowAdminGlossary
{
    public function __invoke(): AdminGlossaryData
    {
        return new AdminGlossaryData(GlossaryTerm::orderBy('term_key')->get()->map(fn (GlossaryTerm $t) => AdminGlossaryTermData::fromModel($t))->all());
    }
}
