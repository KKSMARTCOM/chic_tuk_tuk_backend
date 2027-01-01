<?php

namespace App\Shared\Http;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\Exceptions\InvalidQuery;
use Spatie\QueryBuilder\QueryBuilder;
use Throwable;

/**
 * Le socle des listes paginées de l'administration (2026-09-28).
 *
 * Une seule convention pour toutes les listes, celle de spatie/laravel-query-builder :
 * `?filter[status]=pending&sort=-created_at&page=2&per_page=25`. Chaque action déclare ses
 * filtres et ses tris autorisés ; tout le reste est refusé.
 *
 * Les actions reçoivent un TABLEAU de paramètres et non la requête HTTP : elles restent
 * appelables et testables sans elle. D'où le `new Request($params)`.
 */
final class ListQuery
{
    /** Vingt-cinq lignes, comme la liste des réservations. */
    public const PER_PAGE = 25;

    /** Plafond de sécurité : `per_page=100000` ne doit pas pouvoir tout charger. */
    public const MAX_PER_PAGE = 100;

    /**
     * Prépare la requête : filtres, tris, tri par défaut, déclarés par `$configure`.
     *
     * ⚠️ Un tri ou un filtre hors liste blanche lève `InvalidQuery`, un 400 du paquet. Il est
     * converti ici en `ApiException` : les contrôleurs ne relancent intactes que
     * celles-ci, et le `catch (\Throwable)` de leur `guard()` en ferait sinon un 500.
     *
     * @param  array<string, mixed>  $params
     * @param  Closure(QueryBuilder): QueryBuilder  $configure
     */
    public static function build(Builder|string $subject, array $params, Closure $configure): QueryBuilder
    {
        try {
            return $configure(QueryBuilder::for($subject, new Request($params)));
        } catch (InvalidQuery $e) {
            throw self::refused($e);
        }
    }

    /** Le refus de tout ce qu'une liste ne propose pas : filtre, valeur de filtre ou tri. */
    public static function refused(?Throwable $previous = null): ApiException
    {
        return new ApiException(400, 'INVALID_LIST_QUERY', 'Ce tri ou ce filtre n\'est pas proposé par cette liste.', previous: $previous);
    }

    /**
     * Un filtre d'égalité, qui ignore la valeur vide.
     *
     * ⚠️ Le paquet applique `filter[x]=` tel quel : `where x = ''`, qui sur une colonne
     * `uuid` (un agent, un propriétaire) est une erreur SQL, donc un 500.
     */
    public static function exact(string $name, ?string $column = null): AllowedFilter
    {
        return AllowedFilter::exact($name, $column)->ignore('');
    }

    /** Un filtre sur un identifiant. PostgreSQL refuse de comparer un `uuid` à autre chose : 400, pas 500. */
    public static function uuid(string $name, ?string $column = null): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, $value) use ($name, $column) {
            if ($value === '' || $value === null) {
                return;
            }
            if (! Str::isUuid($value)) {
                throw self::refused();
            }

            $query->where($column ?? $query->qualifyColumn($name), $value);
        });
    }

    /** Une borne de date (`AAAA-MM-JJ`) sur une colonne ; une date impossible est refusée. */
    public static function date(string $name, string $column, string $operator): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, $value) use ($column, $operator) {
            if ($value === '' || $value === null) {
                return;
            }
            if (! is_string($value) || ! Carbon::hasFormat($value, 'Y-m-d') || (int) $value < 1 || Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d') !== $value) {
                throw self::refused();
            }

            $query->whereDate($column, $operator, $value);
        });
    }

    /**
     * L'état choisi, `filter[state]`. `all`, ou rien, ne retient pas de lignes en particulier.
     *
     * @param  array<string, Closure(Builder): mixed>  $states
     */
    public static function state(array $states): AllowedFilter
    {
        return AllowedFilter::callback('state', function (Builder $query, $value) use ($states) {
            if ($value === '' || $value === null || $value === 'all') {
                return;
            }
            if (! is_string($value) || ! isset($states[$value])) {
                throw self::refused();
            }

            $query->where(fn (Builder $inner) => $states[$value]($inner));
        });
    }

    /**
     * Un filtre booléen : `1`, `0`, `true` ou `false` ; la valeur vide ne filtre rien.
     *
     * Pas de `->ignore('')` ici : le paquet compare les valeurs ignorées sans rigueur de
     * type, et `false == ''` écarterait le filtre « inactifs ».
     *
     * @param  (Closure(Builder, bool): mixed)|null  $apply  par défaut `where($name, …)`
     */
    public static function boolean(string $name, ?Closure $apply = null): AllowedFilter
    {
        return AllowedFilter::callback($name, function (Builder $query, $value) use ($name, $apply) {
            if ($value === '' || $value === null) {
                return;
            }

            $flag = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            $apply ? $apply($query, $flag) : $query->where($name, $flag);
        });
    }

    /**
     * La recherche libre, `filter[search]`.
     *
     * ⚠️ Le paquet découpe toute valeur de filtre sur la VIRGULE : « Cotonou, Akpakpa »
     * arriverait en tableau de deux termes. On la recolle, pour chercher ce qui a été tapé.
     *
     * @param  Closure(Builder, string): mixed  $apply  reçoit le terme ; à grouper dans un
     *                                                  `where(fn …)` s'il porte des `or`
     */
    public static function search(Closure $apply): AllowedFilter
    {
        return AllowedFilter::callback('search', function (Builder $query, $value) use ($apply) {
            $term = is_array($value) ? implode(',', $value) : (string) $value;
            if ($term === '') {
                return;
            }

            $apply($query, $term);
        });
    }

    /**
     * Découpe en pages.
     *
     * ⚠️ Un second critère de tri, sur la clé primaire, UNIQUE. Les colonnes de tri ne le
     * sont pas (`created_at`, un nom, un statut), et PostgreSQL ne garantit alors aucun
     * ordre stable entre deux requêtes : une même ligne pourrait paraître sur deux pages,
     * ou sur aucune.
     *
     * @param  array<string, mixed>  $params
     * @param  int|null  $total  le nombre de lignes, si l'appelant l'a déjà compté
     */
    public static function paginate(Builder|QueryBuilder $query, array $params, ?int $total = null): LengthAwarePaginator
    {
        $perPage = max(1, min((int) ($params['per_page'] ?? self::PER_PAGE), self::MAX_PER_PAGE));
        $page = max(1, (int) ($params['page'] ?? 1));

        return $query
            ->orderBy($query->getModel()->getQualifiedKeyName())
            ->paginate($perPage, ['*'], 'page', $page, $total);
    }
}
