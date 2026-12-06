<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\RulesToParameters;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Le corps d'une méthode marquée `#[BodyFromRules]` (2026-12-06, revue finale de Booking) :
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

        $rules = $class::{$attribute->newInstance()->rulesMethod}();
        $parameters = (new RulesToParameters($rules, [], $this->typeTransformer, 'body'))->handle();

        $operation->addRequestBodyObject(
            RequestBodyObject::make()->setContent('application/json', Schema::createFromParameters($parameters))
        );
    }
}
