<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Le tracé d'un trajet le long des rues. */
final class TripPathData extends BaseData
{
    public function __construct(
        /** @var float[][]|null latitude puis longitude de chaque point ; `null` sans tracé */
        #[LiteralTypeScriptType('Array<[number, number]> | null')]
        public ?array $coordinates,
    ) {}
}
