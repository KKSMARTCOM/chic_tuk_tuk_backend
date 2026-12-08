<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un mois du net : le solde dû des fiches validées, l'estimation du mois en cours. `null`
 * pour un véhicule sans fiche validée ce mois-là (en relecture, ou avant les fiches).
 */
final class OwnerEarningsMonthData extends BaseData
{
    public function __construct(
        /** `Y-m` */
        public string $month,
        /** @var list<float|null> un montant par véhicule, dans l'ordre de `vehicles` */
        #[LiteralTypeScriptType('Array<number | null>')]
        public array $amounts,
        public bool $isEstimate,
        public bool $inReview,
    ) {}
}
