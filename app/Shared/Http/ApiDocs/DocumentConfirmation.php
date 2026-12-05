<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\OperationTransformer;
use Dedoc\Scramble\Support\Generator\MediaType;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Spatie\LaravelData\Data;

/**
 * Les champs de confirmation (2026-12-05) : une règle `confirmed` sur `password` exige un
 * `password_confirmation` identique, que la `Data` ne déclare pas — l'extension laravel-data
 * ne le voit donc pas, et la doc menait tout droit au 422. Lu sur les `rules()` de la `Data`
 * reçue par la méthode du contrôleur, ajouté au corps documenté, requis comme son champ.
 */
final class DocumentConfirmation implements OperationTransformer
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $fields = $this->confirmedFields($routeInfo);
        $request = $operation->requestBodyObject;
        $body = $request instanceof RequestBodyObject ? ($request->content['application/json'] ?? null) : null;
        if ($fields === [] || $body === null) {
            return;
        }

        // Scramble range ici soit un MediaType, soit directement le schéma ou sa référence.
        $schema = $body instanceof MediaType ? $body->schema : $body;
        if ($schema instanceof Reference) {
            $schema = $schema->resolve();
        }
        $object = $schema instanceof Schema ? $schema->type : null;
        if (! $object instanceof ObjectType) {
            return;
        }

        foreach ($fields as $field => $required) {
            $name = "{$field}_confirmation";
            if ($object->hasProperty($name)) {
                continue;
            }
            $object->addProperty($name, (new StringType)->setDescription("Recopie de `{$field}`, à l'identique."));
            if ($required) {
                $object->addRequired([$name]);
            }
        }
    }

    /** @return array<string, bool> champ → requis */
    private function confirmedFields(RouteInfo $routeInfo): array
    {
        $class = $routeInfo->route->getControllerClass();
        $method = $routeInfo->route->getActionMethod();
        if (! $class || ! method_exists($class, $method)) {
            return [];
        }

        foreach ((new \ReflectionMethod($class, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            $data = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            if (! $data || ! is_subclass_of($data, Data::class) || ! method_exists($data, 'rules')) {
                continue;
            }
            if ((new \ReflectionMethod($data, 'rules'))->getNumberOfRequiredParameters() > 0) {
                continue;
            }

            $fields = [];
            foreach ($data::rules() as $field => $rules) {
                $rules = is_string($rules) ? explode('|', $rules) : (array) $rules;
                $names = array_map(fn ($rule) => is_string($rule) ? explode(':', $rule)[0] : null, $rules);
                if (! str_contains((string) $field, '.') && in_array('confirmed', $names, true)) {
                    $fields[$field] = in_array('required', $names, true);
                }
            }

            return $fields;
        }

        return [];
    }
}
