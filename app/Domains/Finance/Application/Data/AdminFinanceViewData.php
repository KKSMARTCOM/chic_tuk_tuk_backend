<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Une seconde lecture du montant sur la même période. */
final class AdminFinanceViewData extends BaseData
{
    public function __construct(
        /** @var 'pending'|'generated'|'simple'|'subscription'|'net' */
        public string $key,
        public float $total,
        /** @var FinancePointData[] */
        public array $points,
    ) {}
}
