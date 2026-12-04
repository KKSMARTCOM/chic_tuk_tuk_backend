<?php

namespace App\Shared\Http\ApiDocs;

use Illuminate\Routing\Route;

/**
 * Quelles routes la doc publie : celles de l'API v1 dont le contrôleur appartient à un
 * domaine de `config('api-docs.domains')`.
 */
final class ApiDocs
{
    public static function includes(Route $route): bool
    {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            return false;
        }

        $controller = ltrim((string) $route->getControllerClass(), '\\');

        foreach ((array) config('api-docs.domains', []) as $domain) {
            if (str_starts_with($controller, "App\\Domains\\{$domain}\\")) {
                return true;
            }
        }

        return false;
    }
}
