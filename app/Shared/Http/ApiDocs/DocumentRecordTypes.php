<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\MixedType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use ReflectionClass;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un champ `array` qui porte un objet JSON (2026-12) ou des nombres : l'extension laravel-data le
 * documente en liste de chaînes. Le type TypeScript de la propriété
 * (`#[LiteralTypeScriptType('Record<…>')]`, `'number[]'`) dit ce qu'il est vraiment ; le schéma
 * suit, pour que doc et types générés disent la même chose.
 */
final class DocumentRecordTypes implements DocumentTransformer
{
    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        foreach ($document->components->schemas as $name => $schema) {
            if (! $schema->type instanceof ObjectType || ! $class = $this->dataClass($name)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $literal = $parameter->getAttributes(LiteralTypeScriptType::class)[0] ?? null;
                $type = $literal?->getArguments()[0] ?? '';
                $property = $this->snake($parameter->getName());
                $documented = str_starts_with($type, 'Record<') ? $this->recordType($type) : $this->numbersType($type);
                if (! $documented || ! $schema->type->hasProperty($property)) {
                    continue;
                }
                $schema->type->addProperty($property, $documented);
            }
        }
    }

    private function recordType(string $literal): ObjectType
    {
        $object = new ObjectType;
        if (str_starts_with($literal, 'Record<string, boolean>')) {
            $object->additionalProperties(new BooleanType);
        } else {
            $object->additionalProperties(new MixedType);
        }
        $object->nullable(str_ends_with(trim($literal), '| null'));

        return $object;
    }

    /** Une liste de nombres, ou de paires de nombres (les points d'un tracé). */
    private function numbersType(string $literal): ?ArrayType
    {
        $list = match (preg_replace('/\s*\|\s*null$/', '', $literal)) {
            'number[]' => (new ArrayType)->setItems(new NumberType),
            'Array<[number, number]>' => (new ArrayType)->setItems((new ArrayType)->setItems(new NumberType)->setMin(2)->setMax(2)),
            default => null,
        };
        $list?->nullable(str_ends_with($literal, '| null'));

        return $list;
    }

    /** @return class-string|null la classe `Data` d'un domaine qui porte ce nom de schéma */
    private function dataClass(string $name): ?string
    {
        foreach (glob(app_path("Domains/*/Application/Data/{$name}.php")) ?: [] as $file) {
            $domain = basename(dirname($file, 3));
            $class = "App\\Domains\\{$domain}\\Application\\Data\\{$name}";
            if (class_exists($class)) {
                return $class;
            }
        }

        return null;
    }

    private function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }
}
