<?php

namespace App\Domains\Finance\Domain\Rules;

/** Ce qu'un agent doit à ce jour. */
final readonly class DriverBalance
{
    public function __construct(
        /** Commissions actives moins paiements de commission validés, jamais négatif. */
        public float $commissionsDue = 0,
        /** Paiements de contrat en attente. */
        public float $pendingPayments = 0,
        public int $pendingCount = 0,
    ) {}
}
