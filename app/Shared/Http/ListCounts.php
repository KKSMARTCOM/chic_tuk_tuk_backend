<?php

namespace App\Shared\Http;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Combien de lignes d'une liste répondent à chacun de ses états, en une seule requête.
 *
 * Un état s'écrit une fois, en `where` ordinaires : le même sert à filtrer la liste et à compter.
 */
final class ListCounts
{
    /**
     * @param  Builder|QueryBuilder  $query  la liste filtrée, sans son état
     * @param  array<string, Closure(Builder): mixed>  $states
     * @return array<string, int>
     */
    public static function of(Builder|QueryBuilder $query, array $states): array
    {
        $builder = self::plain($query);
        foreach (array_values($states) as $i => $state) {
            [$sql, $bindings] = self::countWhere($builder, $state);
            $builder->selectRaw("{$sql} as state_{$i}", $bindings);
        }
        $row = $builder->toBase()->first();

        return array_combine(array_keys($states), array_map(fn (int $i) => (int) $row->{"state_{$i}"}, array_keys(array_values($states))));
    }

    /**
     * L'expression qui compte les lignes d'un état, et ses valeurs.
     *
     * @param  Closure(Builder): mixed  $state
     * @return array{0: string, 1: list<mixed>}
     */
    public static function countWhere(Builder $query, Closure $state): array
    {
        $condition = $query->getModel()->newQuery();
        $state($condition);
        $base = $condition->toBase();
        $where = $base->getGrammar()->compileWheres($base);

        return $where === '' ? ['count(*)', []] : ["count(*) filter ({$where})", $base->getBindings()];
    }

    /** Une copie sans tri ni relations : un total n'en a pas besoin. */
    public static function plain(Builder|QueryBuilder $query): Builder
    {
        return (clone ($query instanceof QueryBuilder ? $query->getEloquentBuilder() : $query))->reorder()->setEagerLoads([]);
    }
}
