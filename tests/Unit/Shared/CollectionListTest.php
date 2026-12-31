<?php

namespace Tests\Unit\Shared;

use App\Shared\Http\ApiException;
use App\Shared\Http\CollectionList;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Une petite liste déjà lue : recherche, filtres, états, tri et page, avec les refus des autres listes. */
class CollectionListTest extends TestCase
{
    public function test_la_recherche_ignore_les_accents_et_les_nombres_ignorent_l_etat_choisi(): void
    {
        $result = $this->list(['filter' => ['search' => 'gbeyetin', 'state' => 'paused'], 'sort' => '-name'], $this->rows([
            ['Gbéyétin', true], ['GBÉYÉTIN Jean', false], ['Affagnon', true],
        ]))->result();

        $this->assertSame(['Gbéyétin'], $result['rows']->pluck('name')->all());
        $this->assertSame(['all' => 2, 'paused' => 1], $result['counts']);
        $this->assertSame(1, $result['pagination']->total);
    }

    public function test_une_recherche_avec_virgule_cherche_ce_qui_a_ete_tape(): void
    {
        $result = $this->list(['filter' => ['search' => 'Cotonou, Akpakpa']], $this->rows([
            ['Cotonou, Akpakpa', false], ['Akpakpa', false],
        ]))->result();

        $this->assertSame(['Cotonou, Akpakpa'], $result['rows']->pluck('name')->all());
    }

    public function test_sans_etat_ou_avec_tous_la_liste_est_entiere(): void
    {
        foreach ([[], ['filter' => ['state' => '']], ['filter' => ['state' => 'all', 'search' => '', 'kind' => '']]] as $params) {
            $this->assertCount(2, $this->list($params, $this->rows([['A', true], ['B', false]]))->result()['rows']);
        }
    }

    public function test_un_filtre_retient_ses_lignes_et_compte_dans_les_etats(): void
    {
        $result = $this->list(['filter' => ['kind' => 'b']], $this->rows([['A', true, 'a'], ['B', true, 'b'], ['C', false, 'b']]))->result();

        $this->assertSame(['B', 'C'], $result['rows']->pluck('name')->all());
        $this->assertSame(['all' => 2, 'paused' => 1], $result['counts']);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'filtre inconnu' => [['filter' => ['nope' => '1']]],
            'état inconnu' => [['filter' => ['state' => 'nope']]],
            'état en liste' => [['filter' => ['state' => ['paused']]]],
            'filtre qui n\'est pas un tableau' => [['filter' => 'paused']],
            'tri inconnu' => [['sort' => '-nope']],
            'tri en liste' => [['sort' => ['name']]],
        ];
    }

    #[DataProvider('refused')]
    public function test_un_filtre_un_tri_ou_un_etat_inconnu_est_refuse(array $params): void
    {
        try {
            $this->list($params, $this->rows([['A', true]]))->result();
            $this->fail('Aucun refus.');
        } catch (ApiException $e) {
            $this->assertSame([400, 'INVALID_LIST_QUERY'], [$e->status, $e->errorCode]);
        }
    }

    public function test_une_page_trop_loin_rend_une_liste_vide_et_la_vraie_derniere_page(): void
    {
        $result = $this->list(['page' => 9, 'per_page' => 2], $this->rows([['A', true], ['B', true], ['C', true]]))->result();

        $this->assertSame([], $result['rows']->all());
        $this->assertSame([9, 2, 2, 3], [$result['pagination']->currentPage, $result['pagination']->lastPage, $result['pagination']->perPage, $result['pagination']->total]);
    }

    public function test_les_ex_aequo_gardent_le_meme_ordre_d_une_page_a_l_autre(): void
    {
        $rows = $this->rows(array_map(fn () => ['Pareil', false], range(1, 6)));
        $seen = collect([1, 2, 3])->flatMap(fn (int $page) => $this->list(['sort' => '-name', 'page' => $page, 'per_page' => 2], $rows->shuffle())->result()['rows']->pluck('id'));

        $this->assertSame(['1', '2', '3', '4', '5', '6'], $seen->all());
    }

    public function test_une_valeur_absente_reste_en_bas_dans_les_deux_sens(): void
    {
        $rows = $this->rows([[null, false], ['A', false], ['B', false]]);

        $this->assertSame(['A', 'B', null], $this->list(['sort' => 'name'], $rows)->result()['rows']->pluck('name')->all());
        $this->assertSame(['B', 'A', null], $this->list(['sort' => '-name'], $rows)->result()['rows']->pluck('name')->all());
    }

    public function test_les_nombres_se_trient_en_nombres_et_les_noms_sans_accent_ni_casse(): void
    {
        $rows = collect([(object) ['id' => '1', 'name' => 'Élodie', 'paused' => false, 'kind' => null, 'due' => 1000], (object) ['id' => '2', 'name' => 'eric', 'paused' => false, 'kind' => null, 'due' => 90]]);

        $this->assertSame(['Élodie', 'eric'], $this->list(['sort' => 'name'], $rows)->result()['rows']->pluck('name')->all());
        $this->assertSame([90, 1000], $this->list(['sort' => 'due'], $rows)->result()['rows']->pluck('due')->all());
    }

    private function list(array $params, Collection $rows): CollectionList
    {
        return CollectionList::make($rows, $params)
            ->search(fn (object $row) => [$row->name])
            ->filter('kind', fn (object $row, string $kind) => $row->kind === $kind)
            ->states(['paused' => fn (object $row) => $row->paused])
            ->sort('name', fn (object $row) => $row->name)
            ->sort('due', fn (object $row) => $row->due)
            ->defaultSort('name');
    }

    /** @param list<array{0: ?string, 1: bool, 2?: string}> $rows */
    private function rows(array $rows): Collection
    {
        return collect($rows)->map(fn (array $row, int $i) => (object) ['id' => (string) ($i + 1), 'name' => $row[0], 'paused' => $row[1], 'kind' => $row[2] ?? null, 'due' => $i]);
    }
}
