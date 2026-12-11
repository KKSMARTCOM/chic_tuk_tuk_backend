<?php

namespace App\Domains\Content\Application\Actions;

use App\Domains\Content\Domain\Models\GlossaryTerm;

/** Ajoute un terme au glossaire ; masqué tant que `is_visible` n'est pas vrai. */
final class CreateGlossaryTerm
{
    /** @param  array<string, mixed>  $data  champs validés, terme sans ses espaces autour */
    public function __invoke(array $data): GlossaryTerm
    {
        return GlossaryTerm::create($data);
    }
}
