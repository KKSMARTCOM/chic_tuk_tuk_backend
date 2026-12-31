<?php

namespace App\Shared\Http;

use App\Shared\Data\PaginationData;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Une liste courte déjà lue entière (véhicules, agents, propriétaires, contrats, pauses), filtrée,
 * comptée, triée et découpée en mémoire.
 *
 * Ses états viennent de règles PHP que la base ne sait pas refaire. La convention est celle de
 * `ListQuery` : `filter[…]`, `sort`, `page`, `per_page`, et le même refus de tout ce qui n'est pas
 * proposé. Chaque ligne porte un `id`, qui départage les ex aequo.
 */
final class CollectionList
{
    private ?Closure $texts = null;

    /** @var array<string, Closure> */
    private array $filters = [];

    /** @var array<string, Closure>|null */
    private ?array $states = null;

    /** @var array<string, Closure> */
    private array $sorts = [];

    private string $defaultSort = '';

    /** @param  array<string, mixed>  $params */
    private function __construct(private readonly Collection $rows, private readonly array $params) {}

    /** @param  array<string, mixed>  $params */
    public static function make(Collection $rows, array $params): self
    {
        return new self($rows, $params);
    }

    /** @param  Closure(mixed): list<string|null>  $texts  les textes d'une ligne où chercher `filter[search]` */
    public function search(Closure $texts): self
    {
        $this->texts = $texts;

        return $this;
    }

    /** @param  Closure(mixed, string): bool  $keep */
    public function filter(string $name, Closure $keep): self
    {
        $this->filters[$name] = $keep;

        return $this;
    }

    /** @param  array<string, Closure(mixed): bool>  $states  les choix de `filter[state]` ; `all` s'y ajoute */
    public function states(array $states): self
    {
        $this->states = $states;

        return $this;
    }

    /** @param  Closure(mixed): (string|int|float|bool|null)  $value */
    public function sort(string $name, Closure $value): self
    {
        $this->sorts[$name] = $value;

        return $this;
    }

    public function defaultSort(string $sort): self
    {
        $this->defaultSort = $sort;

        return $this;
    }

    /**
     * Les nombres par état suivent la recherche et les filtres, jamais l'état choisi.
     *
     * @return array{rows: Collection, counts: array<string, int>, pagination: PaginationData}
     */
    public function result(): array
    {
        $given = $this->given();
        $state = $given['state'] ?? 'all';
        $rows = $this->rows;
        foreach ($given as $name => $value) {
            $rows = match (true) {
                $name === 'state' => $rows,
                $name === 'search' => $rows->filter(fn (mixed $row) => $this->contains($row, $value)),
                default => $rows->filter(fn (mixed $row) => $this->filters[$name]($row, $value)),
            };
        }

        $counts = ['all' => $rows->count(), ...array_map(fn (Closure $is) => $rows->filter($is)->count(), $this->states ?? [])];
        $kept = $this->sorted($state === 'all' ? $rows : $rows->filter($this->states[$state]));

        $perPage = max(1, min((int) ($this->params['per_page'] ?? ListQuery::PER_PAGE), ListQuery::MAX_PER_PAGE));
        $page = max(1, (int) ($this->params['page'] ?? 1));

        return [
            'rows' => $kept->forPage($page, $perPage)->values(),
            'counts' => $counts,
            'pagination' => new PaginationData($page, max(1, (int) ceil($kept->count() / $perPage)), $perPage, $kept->count()),
        ];
    }

    /** Sans accents ni casse, comme on le tape. */
    public static function plain(string $text): string
    {
        return Str::lower(Str::ascii(trim($text)));
    }

    /**
     * Les filtres remplis, une fois leurs noms et l'état reconnus.
     *
     * @return array<string, string>
     */
    private function given(): array
    {
        $filters = $this->params['filter'] ?? [];
        if (! is_array($filters)) {
            throw ListQuery::refused();
        }

        $given = [];
        foreach ($filters as $name => $value) {
            $known = isset($this->filters[$name]) || ($name === 'search' && $this->texts) || ($name === 'state' && $this->states !== null);
            if (! $known || is_array($value)) {
                throw ListQuery::refused();
            }
            if (trim((string) $value) !== '') {
                $given[$name] = (string) $value;
            }
        }
        if (isset($given['state']) && $given['state'] !== 'all' && ! isset($this->states[$given['state']])) {
            throw ListQuery::refused();
        }

        return $given;
    }

    private function contains(mixed $row, string $term): bool
    {
        $term = self::plain($term);

        return collect(($this->texts)($row))->contains(fn (?string $text) => $text !== null && str_contains(self::plain($text), $term));
    }

    private function sorted(Collection $rows): Collection
    {
        $asked = $this->params['sort'] ?? '';
        if (! is_string($asked)) {
            throw ListQuery::refused();
        }

        $by = [];
        foreach (array_filter(explode(',', $asked === '' ? $this->defaultSort : $asked)) as $sort) {
            $name = ltrim($sort, '-');
            $value = $this->sorts[$name] ?? throw ListQuery::refused();
            $descending = str_starts_with($sort, '-');
            $by[] = fn (mixed $a, mixed $b) => self::compare($value($a), $value($b), $descending);
        }
        $by[] = fn (mixed $a, mixed $b) => data_get($a, 'id') <=> data_get($b, 'id');

        return $rows->sort(function (mixed $a, mixed $b) use ($by) {
            foreach ($by as $compare) {
                if (($order = $compare($a, $b)) !== 0) {
                    return $order;
                }
            }

            return 0;
        })->values();
    }

    /** Une valeur absente reste en bas, dans les deux sens. */
    private static function compare(mixed $a, mixed $b, bool $descending): int
    {
        if ($a === null || $b === null) {
            return ($a === null) <=> ($b === null);
        }
        $order = is_string($a) && is_string($b) ? strnatcmp(self::plain($a), self::plain($b)) : $a <=> $b;

        return $descending ? -$order : $order;
    }
}
