<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\Payment;
use App\Shared\Http\ApiException;

/**
 * Annuler un paiement — ex-`PaymentService::cancelPayment()`, déplacé sans changement le
 * 2026-09-27.
 */
final class CancelPayment
{
    /**
     * Annuler un paiement, en attente ou validé, et le dire à l'agent.
     *
     * Décidé le 2026-09-26 : un paiement validé ne se supprime pas, il s'annule — il sort
     * des sommes payées et garde sa trace. On n'annule pas deux fois.
     */
    public function __invoke(Payment $payment): Payment
    {
        // Un paiement compté par une fiche validée ne s'annule plus : la fiche
        // envoyée au propriétaire deviendrait fausse. On annule d'abord la fiche.
        if ($payment->remunerationStatement?->status === 'validated') {
            throw new ApiException(409, 'PAYMENT_IN_VALIDATED_STATEMENT', 'Ce paiement est compté dans une fiche de rémunération validée : annulez d\'abord la fiche.');
        }

        if ($payment->status === 'cancelled') {
            throw new ApiException(409, 'PAYMENT_ALREADY_CANCELLED', 'Ce paiement est déjà annulé.');
        }

        $payment->update(['status' => 'cancelled']);

        // Un agent qui comptait sur cette somme a le droit de l'apprendre autrement
        // qu'en s'en apercevant.
        app(FinanceNotifications::class)->paymentCancelled($payment->fresh()->load('driver.user'));

        return $payment->refresh();
    }
}
