<?php

namespace App\Domains\Booking\Presentation\Api\V1\Public;

use App\Domains\Booking\Application\Actions\SearchPlaces;
use App\Domains\Booking\Application\Data\PlaceSearchData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

#[Group('Booking — Public')]
final class PlaceController
{
    use GuardsInternalFailures;

    private const MIN_LENGTH = 2;

    private const MAX_LENGTH = 100;

    /**
     * Chercher un lieu.
     *
     * Sous 2 caractères, une liste vide sans rien interroger (spec
     * 2026-10-27-recherche-de-lieux, §4.1). `SearchPlaces` ne lève pas sur la panne d'un
     * moteur ; la garde ne couvre que l'imprévu.
     *
     * Au plus 8 suggestions, les lieux populaires d'abord. Sous 2 caractères : liste vide ;
     * plus de 100 : 422. Limitée à 120 par minute.
     */
    public function index(Request $request, SearchPlaces $search): PlaceSearchData
    {
        // Un `q[]=…` (robots) se lit comme une saisie vide, sans erreur au journal.
        $raw = $request->query('q');
        $query = is_string($raw) ? trim($raw) : '';

        if (mb_strlen($query) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['q' => 'La recherche ne dépasse pas 100 caractères.']);
        }
        if (mb_strlen($query) < self::MIN_LENGTH) {
            return new PlaceSearchData([]);
        }

        return $this->guard($request, 'la recherche de lieux', 'La recherche de lieux est momentanément indisponible.', 'PLACE_SEARCH_FAILED',
            fn () => $search($query), []);
    }
}
