<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Notifications\FinanceNotifications;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Annuler plusieurs paiements d'un coup, avec un motif (2026-10-01) — le nettoyage d'avant
 * reconstitution : montants globaux remplacés par des paiements journaliers, doublons.
 *
 * Tout ou rien, et les mêmes refus qu'une annulation à l'unité. SILENCIEUSE par défaut,
 * comme la validation groupée. Un refus nomme les paiements en cause (`payment_ids`). Verrous dans l'ordre du projet : contrats véhicule, puis
 * paiements.
 */
final class CancelPaymentsBatch
{
    public function __construct(private readonly FinanceNotifications $notifier) {}

    /**
     * @param  list<string>  $paymentIds
     * @param  list<string>  $pendingIds  ceux que l'écran montrait en attente : validés depuis, ils ne s'annulent pas
     */
    public function __invoke(array $paymentIds, string $reason, bool $notifyDrivers, array $pendingIds = []): int
    {
        $payments = DB::transaction(function () use ($paymentIds, $reason, $pendingIds) {
            $vehicleContractIds = Payment::query()->whereIn('id', $paymentIds)->whereNotNull('vehicle_contract_id')
                ->distinct()->orderBy('vehicle_contract_id')->pluck('vehicle_contract_id');
            VehicleContract::query()->whereIn('id', $vehicleContractIds)->orderBy('id')->lockForUpdate()->get();
            $payments = Payment::query()->with('remunerationStatement')->whereIn('id', $paymentIds)->lockForUpdate()->get();

            self::refuse('PAYMENT_NOT_FOUND', 'Des paiements de la sélection n\'existent plus.', array_diff(array_unique($paymentIds), $payments->modelKeys()));
            self::refuse('PAYMENT_IN_VALIDATED_STATEMENT', 'Un paiement de la sélection est compté dans une fiche de rémunération validée : annulez d\'abord la fiche.',
                $payments->filter(fn (Payment $p) => $p->remunerationStatement?->status === 'validated')->modelKeys());
            self::refuse('PAYMENT_ALREADY_CANCELLED', 'Un paiement de la sélection est déjà annulé.', $payments->where('status', 'cancelled')->modelKeys());
            self::refuse('PAYMENT_STATUS_CHANGED', 'Un paiement de la sélection a été validé entre-temps.',
                $payments->where('status', 'completed')->whereIn('id', $pendingIds)->modelKeys());

            foreach ($payments as $payment) {
                $payment->update([
                    'status' => 'cancelled',
                    'notes' => trim(($payment->notes ? $payment->notes."\n" : '').'Annulé : '.$reason),
                ]);
            }

            return $payments;
        });

        if ($notifyDrivers) {
            $payments->each(fn (Payment $p) => $this->notifier->paymentCancelled($p->fresh()->load('driver.user')));
        }

        return $payments->count();
    }

    /** @param  array<int, string>  $paymentIds  les paiements en cause ; aucun : rien à refuser */
    private static function refuse(string $code, string $message, array $paymentIds): void
    {
        if ($paymentIds !== []) {
            throw new ApiException(409, $code, $message, ['payment_ids' => array_values($paymentIds)]);
        }
    }
}
