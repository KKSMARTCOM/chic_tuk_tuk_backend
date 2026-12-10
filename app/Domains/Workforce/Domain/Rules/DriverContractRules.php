<?php

namespace App\Domains\Workforce\Domain\Rules;

use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;

/**
 * Les règles d'un contrat agent partagées par sa modification et sa suppression.
 *
 * Déplacées de `DriverContractService` le 2026-09-27, sans changement.
 */
final class DriverContractRules
{
    /**
     * Des pauses agent ou des paiements : le contrat a servi. Un contrat provisoire n'a servi que
     * s'il porte une pause ou un paiement de CONTRAT : l'agent prend des courses dès son ajout, et
     * ses commissions s'y rattachent (2026-12-09). Supprimé, il les laisse à l'agent, détachées.
     */
    public static function hasHistory(DriverContract $contract): bool
    {
        $payments = $contract->payments();
        if ($contract->isProvisional()) {
            $payments->where('payment_type', 'contract');
        }

        return $contract->leaveRequests()->exists() || $payments->exists();
    }

    /** Un contrat au début provisoire ne produit ni paiement ni fin (2026-12-09). */
    public static function assertStarted(DriverContract $contract): void
    {
        if ($contract->isProvisional()) {
            throw new ApiException(409, 'DRIVER_CONTRACT_NOT_STARTED', 'Le début effectif de ce contrat n\'est pas encore confirmé.');
        }
    }
}
