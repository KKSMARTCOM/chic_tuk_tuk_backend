<?php

namespace App\Shared\Data;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;
use Symfony\Component\HttpFoundation\Response;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Classe de base de tous les DTO de l'API.
 *
 * Une classe Data remplit deux rôles à la fois : elle porte les règles de validation
 * en entrée (à la place d'un FormRequest) et la sérialisation en sortie (à la place
 * d'une JsonResource). C'est la convention retenue pour ce projet — ne pas réintroduire
 * de FormRequest ni de JsonResource dans le nouveau code.
 *
 * Le mapping snake_case est appliqué dans les deux sens : les propriétés PHP peuvent
 * être nommées en camelCase, le JSON échangé avec les fronts Nuxt reste en snake_case,
 * cohérent avec les colonnes de la base et avec les payloads Blade actuels.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
abstract class BaseData extends Data
{
    private bool $created = false;

    /** La réponse rendue sera un 201 : une création, à demander explicitement. */
    public function created(): static
    {
        $this->created = true;

        return $this;
    }

    /**
     * ⚠️ 200 par défaut, quel que soit le verbe (2026-12). laravel-data renvoie 201 pour
     * toute `Data` rendue sur un POST : `/auth/login` ou `/admin/users/{user}/status`,
     * des POST qui ne créent rien, auraient changé de statut.
     */
    protected function calculateResponseStatus(Request $request): int
    {
        return $this->created ? Response::HTTP_CREATED : Response::HTTP_OK;
    }
}
