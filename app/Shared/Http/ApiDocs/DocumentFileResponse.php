<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Le contenu réel d'une méthode marquée `#[FileResponse]` : sa réponse 200 devient un
 * fichier binaire du type annoncé. Sans quoi la doc promettrait du JSON, ou rien.
 */
final class DocumentFileResponse implements OperationTransformer
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $class = $routeInfo->route->getControllerClass();
        $method = $routeInfo->route->getActionMethod();

        if (! $class || ! method_exists($class, $method)) {
            return;
        }

        $marker = ((new \ReflectionMethod($class, $method))->getAttributes(FileResponse::class)[0] ?? null)?->newInstance();
        if ($marker === null) {
            return;
        }

        $file = Response::make(200)
            ->setDescription('Le fichier.')
            ->setContent($marker->mediaType, Schema::fromType((new StringType)->format('binary')));

        $responses = array_values(array_filter($operation->responses ?? [],
            fn ($response) => ! ($response instanceof Response && (string) $response->code === '200')));
        $operation->responses = [$file, ...$responses];
    }
}
