<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Domain\Models\DriverContract;

/** Le contrat confirmé, et le nombre de paiements des jours passés générés avec lui. */
final class ConfirmStartResult
{
    public function __construct(
        public readonly DriverContract $contract,
        public readonly int $generatedPayments,
    ) {}
}
