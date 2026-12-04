<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Ajoute à la description d'une opération la permission que sa route exige, lue sur son
 * middleware `permission:a,b` (une seule des permissions suffit) : la doc ne peut pas
 * diverger du routage.
 */
final class DocumentPermission implements OperationTransformer
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $permissions = [];
        foreach ($routeInfo->route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'permission:')) {
                array_push($permissions, ...explode(',', substr($middleware, strlen('permission:'))));
            }
        }

        if ($permissions === []) {
            return;
        }

        $line = '**Permission :** '.implode(' ou ', array_map(fn (string $p) => "`{$p}`", array_unique($permissions)));
        $operation->description(trim($operation->description."\n\n".$line));
    }
}
