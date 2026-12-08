<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Un jour, une tranche de 7 jours ou un mois de la période, bornes comprises (`Y-m-d`). */
final class EarningsBucketData extends BaseData
{
    public function __construct(
        public string $start,
        public string $end,
        /** @var float[] un montant par véhicule, dans l'ordre de `vehicles` */
        public array $amounts,
    ) {}
}
