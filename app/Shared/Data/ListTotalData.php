<?php

namespace App\Shared\Data;

/** Le pied d'une liste : tout ce qui répond aux filtres, pas seulement la page. */
final class ListTotalData extends BaseData
{
    public function __construct(
        public int $count,
        public float $amount,
    ) {}
}
