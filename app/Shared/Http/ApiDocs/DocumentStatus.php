<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Le statut réel d'une méthode marquée : `#[Created]` → 201, `#[NoContent]` → 204 sans
 * corps. Sa réponse 200 déduite prend ce statut ; sans quoi la doc annoncerait un 200 qui
 * n'arrive jamais.
 */
final class DocumentStatus implements OperationTransformer
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $class = $routeInfo->route->getControllerClass();
        $method = $routeInfo->route->getActionMethod();

        if (! $class || ! method_exists($class, $method)) {
            return;
        }

        $reflection = new \ReflectionMethod($class, $method);
        $status = match (true) {
            $reflection->getAttributes(Created::class) !== [] => 201,
            $reflection->getAttributes(NoContent::class) !== [] => 204,
            default => null,
        };
        if ($status === null) {
            return;
        }

        foreach ($operation->responses ?? [] as $response) {
            if ($response instanceof Response && (string) $response->code === '200') {
                $response->code = $status;
                if ($status === 204) {
                    $response->content = [];
                    $response->setDescription('Pas de contenu.');
                }
            }
        }
    }
}
