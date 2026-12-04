<?php

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * L'accès à la doc OpenAPI (`/docs/api`, `/docs/api.json`) : HTTP Basic, identifiants
 * dans `API_DOCS_USER` et `API_DOCS_PASSWORD`. Sans eux, la doc n'existe pas (404) : un
 * oubli de configuration ne peut pas l'ouvrir à tout le monde.
 */
final class ProtectApiDocs
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = (string) config('api-docs.user');
        $password = (string) config('api-docs.password');

        if ($user === '' || $password === '') {
            abort(404);
        }

        if (! hash_equals($user, (string) $request->getUser()) || ! hash_equals($password, (string) $request->getPassword())) {
            return response('Identifiants requis.', 401, ['WWW-Authenticate' => 'Basic realm="API Chic TukTuk"']);
        }

        return $next($request);
    }
}
