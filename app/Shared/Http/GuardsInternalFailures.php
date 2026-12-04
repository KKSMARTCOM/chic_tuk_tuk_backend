<?php

namespace App\Shared\Http;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Le try/catch de chaque méthode de contrôleur, écrit une seule fois (2026-12).
 *
 * ⚠️ Les trois règles du projet :
 *   1. `ValidationException`, `ApiException` et `ModelNotFoundException` sont relancées
 *      telles quelles : ce sont les réponses voulues de l'API (422, 4xx métier, 404).
 *   2. Le message de l'exception va au JOURNAL, jamais dans la réponse : il contient
 *      souvent un fragment SQL ou un chemin de fichier.
 *   3. On attrape `\Throwable` : les `\Error` (TypeError…) n'héritent pas d'`Exception`.
 *
 * Une panne devient `InternalFailure`, rendue en `500 {message, code}`.
 */
trait GuardsInternalFailures
{
    /**
     * @param  string  $what  « la liste des rôles » : complète « Erreur lors de … » au journal
     * @param  string  $message  le message rendu à l'appelant
     * @param  string  $code  le code propre à l'opération (ADMIN_ROLES_FAILED…)
     * @param  array<string, mixed>|null  $context  contexte du journal ; par défaut l'utilisateur
     */
    protected function guard(Request $request, string $what, string $message, string $code, \Closure $action, ?array $context = null): mixed
    {
        try {
            return $action();
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error("Erreur lors de {$what} : ".$e->getMessage(), [
                'exception' => $e,
                ...($context ?? ['user_id' => $request->user()?->id]),
            ]);

            throw new InternalFailure($code, $message, $e);
        }
    }
}
