<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse d'une annulation groupée : combien de paiements ont été annulés. */
final class PaymentsCancelledData extends BaseData
{
    public function __construct(
        public int $cancelled,
    ) {}
}
