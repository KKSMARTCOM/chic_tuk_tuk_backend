<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Types\BooleanType;
use Dedoc\Scramble\Support\Generator\Types\MixedType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use ReflectionClass;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un champ `array` qui porte un objet JSON (2026-12) : l'extension laravel-data le documente en
 * liste de chaînes. Le type TypeScript de la propriété (`#[LiteralTypeScriptType('Record<…>')]`)
 * dit ce qu'il est vraiment ; le schéma suit, pour que doc et types générés disent la même chose.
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
                if (! str_starts_with($type, 'Record<') || ! $schema->type->hasProperty($property)) {
                    continue;
                }
                $schema->type->addProperty($property, $this->recordType($type));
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
