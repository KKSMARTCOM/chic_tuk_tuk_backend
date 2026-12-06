<?php

namespace App\Shared\Http\ApiDocs;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;

/**
 * `pickup_at` est une heure murale (2026-12-06, revue finale de Booking) : il part en ISO 8601
 * SANS décalage, heure du Bénin. L'extension laravel-data ne lit pas le PHPDoc des propriétés ;
 * la phrase est donc posée sur chaque schéma qui porte le champ, là où le développeur le lit.
 */
final class DocumentWallClockTimes implements DocumentTransformer
{
    public const DESCRIPTION = 'Heure murale du Bénin (UTC+1), en ISO 8601 sans décalage '
        .'(`2026-10-05T08:00:00`) : ce n\'est pas un instant. Lue en UTC, elle glisserait d\'une heure.';

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        foreach ($document->components->schemas as $schema) {
            if ($schema->type instanceof ObjectType && $schema->type->hasProperty('pickup_at')) {
                $schema->type->getProperty('pickup_at')->setDescription(self::DESCRIPTION);
            }
        }
    }
}
