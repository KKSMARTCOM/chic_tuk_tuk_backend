<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use ReflectionClass;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un champ texte qui ne prend qu'une liste de valeurs : son type TypeScript les énumère
 * (`#[LiteralTypeScriptType("'none' | 'existing' | 'renewal'")]`), l'extension laravel-data
 * n'en documente qu'un `string`. Le schéma reçoit la même liste, pour que doc et types
 * générés disent la même chose.
 */
final class DocumentLiteralUnions implements DocumentTransformer
{
    private const UNION = "/^'[^']*'(\\s*\\|\\s*'[^']*')*(\\s*\\|\\s*null)?$/";

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        foreach ($document->components->schemas as $name => $schema) {
            if (! $schema->type instanceof ObjectType || ! $class = $this->dataClass($name)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
                $attribute = $parameter->getAttributes(LiteralTypeScriptType::class)[0] ?? null;
                $literal = trim((string) ($attribute?->getArguments()[0] ?? ''));
                $property = $this->snake($parameter->getName());
                if (! preg_match(self::UNION, $literal) || ! $schema->type->hasProperty($property)) {
                    continue;
                }
                $current = $schema->type->getProperty($property);
                if (! $current instanceof StringType) {
                    continue;
                }
                preg_match_all("/'([^']*)'/", $literal, $values);
                $current->enum($values[1]);
                if (preg_match('/\|\s*null$/', $literal)) {
                    $current->nullable(true);
                }
            }
        }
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
