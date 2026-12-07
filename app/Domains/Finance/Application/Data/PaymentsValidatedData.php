<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse d'une validation groupée : combien de paiements ont été validés. */
final class PaymentsValidatedData extends BaseData
{
    public function __construct(
        public int $validated,
    ) {}
}
