<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Instantanés du JSON des routes (2026-12, spec §7 critère 5).
 *
 * `tests/Fixtures/{dossier}/{nom}.json` garde `{status, body}`. Les valeurs qui changent à
 * chaque exécution (identifiants, jetons, dates) sont remplacées par un repère ; tout le
 * reste — clés, casse, nulls, ordre des listes, montants, statuts, libellés — est comparé
 * tel quel. Une classe peut ajouter ses clés instables par `volatileKeys()`.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
trait AssertsResponseSnapshots
{
    protected function snapshot(string $dir, string $name, TestResponse $response): void
    {
        $actual = ['status' => $response->status(), 'body' => $this->normalizeSnapshot($response->json())];
        $file = base_path("tests/Fixtures/{$dir}/{$name}.json");

        if (! env('UPDATE_SNAPSHOTS') && ! file_exists($file)) {
            // Écrit en silence, il se comparerait à lui-même : le garde-fou disparaîtrait.
            $this->fail("instantané {$name} absent : le créer par UPDATE_SNAPSHOTS=1");
        }

        if (env('UPDATE_SNAPSHOTS')) {
            if (! is_dir(dirname($file))) {
                mkdir(dirname($file), 0775, true);
            }
            // Écrit puis comparé à lui-même : une méthode écrit tous ses instantanés d'un passage.
            file_put_contents($file, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        }

        $this->assertSame(json_decode((string) file_get_contents($file), true), $actual, "réponse de {$name}");
    }

    /**
     * Clés dont la valeur change à chaque exécution, propres à un domaine.
     *
     * @return list<string>
     */
    protected function volatileKeys(): array
    {
        return [];
    }

    /**
     * Garder la FORME des dates (chiffres masqués) au lieu de `<date>` : un décalage ajouté ou
     * retiré (`pickup_at`, heure murale du Bénin) change alors l'instantané.
     */
    protected function keepDateShape(): bool
    {
        return false;
    }

    private function normalizeSnapshot(mixed $value, int|string|null $key = null): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->normalizeSnapshot($v, $k);
            }

            return $out;
        }
        if (is_string($key) && in_array($key, $this->volatileKeys(), true) && $value !== null) {
            return '<'.$key.'>';
        }
        // Les identifiants entiers suivent une séquence qu'un retour arrière de
        // transaction ne remet pas à zéro.
        if (is_int($value) && $key === 'id') {
            return '<id>';
        }
        if (! is_string($value)) {
            return $value;
        }

        return match (true) {
            (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) => '<uuid>',
            (bool) preg_match('/^\d+\|[A-Za-z0-9]{20,}$/', $value) => '<jeton>',
            (bool) preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value) => $this->keepDateShape() ? preg_replace('/\d/', '9', $value) : '<date>',
            default => $value,
        };
    }
}
