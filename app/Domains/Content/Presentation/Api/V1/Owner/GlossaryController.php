<?php

namespace App\Domains\Content\Presentation\Api\V1\Owner;

use App\Domains\Content\Application\Actions\ListOwnerGlossary;
use App\Domains\Content\Application\Data\OwnerGlossaryTermData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Le glossaire de l'espace propriétaire, en lecture : les seuls termes visibles, par ordre alphabétique. */
#[Group('Content — Propriétaire')]
final class GlossaryController
{
    use GuardsInternalFailures;

    /**
     * Le glossaire du propriétaire.
     *
     * Les seuls termes visibles, par ordre alphabétique sans tenir compte de la casse ni des accents.
     * La définition n'arrive que rendue en HTML sûr (`definition_html`), jamais en Markdown.
     *
     * @return list<OwnerGlossaryTermData>
     */
    public function index(Request $request, ListOwnerGlossary $list): array
    {
        return $this->guard($request, 'la lecture du glossaire', 'Le glossaire n\'a pas pu être chargé. Réessayez.', 'OWNER_GLOSSARY_READ_FAILED', fn () => $list());
    }
}
