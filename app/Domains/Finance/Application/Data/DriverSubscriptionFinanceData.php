<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Revenus acquis et versements rattachés à un abonnement exécuté par l'agent. */
final class DriverSubscriptionFinanceData extends BaseData
{
    public function __construct(
        public string $subscriptionId,
        public string $bookingNumber,
        public int $bookingsCount,
        public float $amount,
        public float $paid,
        public float $balanceDue,
    ) {}
}
