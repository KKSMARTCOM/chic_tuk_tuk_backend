<?php

namespace App\Domains\Finance\Application\Data;

use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Un montant de la période, sa courbe et le même montant sur la période d'avant. */
final class AdminFinanceMeasureData extends BaseData
{
    public function __construct(
        public FinanceMeasure $key,
        public float $total,
        /** `null` quand aucune période d'avant n'est demandée, ou qu'elle commence avant l'activité. */
        public ?float $previous,
        #[LiteralTypeScriptType("'day' | 'week' | 'month'")]
        public string $granularity,
        /** @var FinancePointData[] */
        public array $points,
    ) {}
}
