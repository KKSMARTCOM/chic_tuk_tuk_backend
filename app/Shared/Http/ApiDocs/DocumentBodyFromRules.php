<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\RulesToParameters;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Le corps d'une méthode marquée `#[BodyFromRules]` (2026-12-06) :
 * les règles de sa classe, converties par le même outil que Scramble emploie pour une
 * validation qu'il voit. La validation elle-même ne change pas.
 */
final class DocumentBodyFromRules implements OperationTransformer
{
    public function __construct(private readonly TypeTransformer $typeTransformer) {}

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $class = $routeInfo->route->getControllerClass();
        $method = $routeInfo->route->getActionMethod();
        if (! $class || ! method_exists($class, $method)) {
            return;
        }
        $attribute = (new \ReflectionMethod($class, $method))->getAttributes(BodyFromRules::class)[0] ?? null;
        if ($attribute === null) {
            return;
        }

        $marker = $attribute->newInstance();
        $rules = $marker->data !== null ? $marker->data::rules() : $class::{$marker->rulesMethod}();
        $parameters = (new RulesToParameters($rules, [], $this->typeTransformer, 'body'))->handle();

        // Les champs du corps ne sont pas aussi des paramètres de query.
        $operation->parameters = array_values(array_filter(
            $operation->parameters,
            fn ($parameter) => ! ($parameter instanceof Parameter && $parameter->in === 'query' && array_key_exists($parameter->name, $rules)),
        ));

        $operation->addRequestBodyObject(
            RequestBodyObject::make()->setContent('application/json', Schema::createFromParameters($parameters))
        );
    }
}
