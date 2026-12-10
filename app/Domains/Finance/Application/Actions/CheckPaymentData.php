<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;

/**
 * Les contrôles d'un paiement avant sa création ou sa modification — ex-
 * `PaymentService::validatePaymentData()`, déplacé sans changement le 2026-09-27.
 *
 * ⚠️ `$data` est passé PAR RÉFÉRENCE, comme dans l'original : les contrôles complètent
 * la charge utile de l'appelant.
 */
final class CheckPaymentData
{
    public function __construct(private readonly ComputeDriverSubscriptionRevenue $computeRevenue) {}

    /**
     * Valider les données de paiement selon le type
     */
    public function __invoke(array &$data, ?string $existingPaymentId = null): void
    {
        $data['payment_type'] = $data['payment_type'] ?? 'commission';

        if ($data['payment_type'] === 'commission') {
            // $driver = Driver::findOrFail($data['driver_id']);
            $totalDue = Commission::where('driver_id', $data['driver_id'])->where('status', 'active')->sum('amount');
            // Les paiements ANNULÉS ne comptent plus comme payés (2026-09-26).
            $totalPaid = Payment::where('driver_id', $data['driver_id'])->where('payment_type', 'commission')
                ->where('status', '!=', 'cancelled');

            if ($existingPaymentId) {
                $totalPaid->where('id', '!=', $existingPaymentId);
            }

            $totalPaid = $totalPaid->sum('amount');
            $remaining = $totalDue - $totalPaid;

            if ($data['amount'] > $remaining) {
                throw new ApiException(
                    409,
                    'PAYMENT_EXCEEDS_BALANCE',
                    "Le montant saisi ({$data['amount']}) dépasse la commission restante due ({$remaining})."
                );
            }

            return;
        }

        if ($data['payment_type'] === 'subscription_revenue') {
            $revenue = ($this->computeRevenue)($data['driver_id']);
            $existingPayment = $existingPaymentId ? Payment::find($existingPaymentId) : null;
            $subscriptionId = $data['subscription_booking_id'] ?? $existingPayment?->subscription_booking_id;

            if ($subscriptionId === null && $existingPayment && $existingPayment->subscription_booking_id === null) {
                $remaining = $revenue['balance_due'] + (float) $existingPayment->amount;
                if ($data['amount'] > $remaining) {
                    throw new ApiException(
                        409,
                        'PAYMENT_EXCEEDS_BALANCE',
                        "Le montant saisi ({$data['amount']}) dépasse le revenu abonnement restant dû ({$remaining})."
                    );
                }

                return;
            }

            if ($subscriptionId === null) {
                throw new ApiException(409, 'SUBSCRIPTION_REQUIRED', 'Choisissez l’abonnement concerné par ce paiement.');
            }

            $subscription = $revenue['subscriptions']->firstWhere('subscription_id', $subscriptionId);
            if ($subscription === null) {
                throw new ApiException(409, 'SUBSCRIPTION_REVENUE_NOT_FOUND', 'Cet abonnement ne présente aucun revenu payable pour cet agent.');
            }

            if ($existingPayment && $existingPayment->subscription_booking_id !== null
                && $existingPayment->subscription_booking_id !== $subscriptionId) {
                throw new ApiException(409, 'PAYMENT_SUBSCRIPTION_IMMUTABLE', 'L’abonnement rattaché à ce paiement ne peut pas être modifié.');
            }

            $subscriptionRemaining = (float) $subscription['balance_due'];
            $remaining = (float) $revenue['balance_due'];
            if ($existingPayment) {
                $previousAmount = (float) $existingPayment->amount;
                $remaining += $previousAmount;
                $subscriptionRemaining += $previousAmount;
            }

            $maximum = min($subscriptionRemaining, $remaining);
            if ($data['amount'] > $maximum) {
                throw new ApiException(
                    409,
                    'PAYMENT_EXCEEDS_BALANCE',
                    "Le montant saisi ({$data['amount']}) dépasse le revenu abonnement restant dû pour cet abonnement ou le solde global ({$maximum})."
                );
            }

            return;
        }

        if ($data['payment_type'] === 'contract') {
            if (empty($data['vehicle_contract_id']) && empty($data['driver_contract_id'])) {
                throw new ApiException(409, 'PAYMENT_WITHOUT_CONTRACT', 'Un paiement contractuel doit être lié à un contrat agent ou véhicule.');
            }

            if (! empty($data['driver_contract_id'])) {
                $driverContract = DriverContract::findOrFail($data['driver_contract_id']);
                DriverContractRules::assertStarted($driverContract);

                if (empty($data['vehicle_contract_id'])) {
                    $data['vehicle_contract_id'] = $driverContract->vehicle_contract_id;
                }
            }

            if (! empty($data['vehicle_contract_id'])) {
                $vehicleContract = VehicleContract::findOrFail($data['vehicle_contract_id']);
                // Les paiements ANNULÉS ne comptent plus comme payés (2026-09-26).
                $contractPaid = Payment::where('vehicle_contract_id', $vehicleContract->id)->where('payment_type', 'contract')
                    ->where('status', '!=', 'cancelled');

                if ($existingPaymentId) {
                    $contractPaid->where('id', '!=', $existingPaymentId);
                }

                $contractPaid = $contractPaid->sum('amount');

                $remaining = max(0, (float) $vehicleContract->total_amount - $contractPaid);

                if ($data['amount'] > $remaining) {
                    throw new ApiException(
                        409,
                        'PAYMENT_EXCEEDS_BALANCE',
                        "Le montant saisi ({$data['amount']}) dépasse le solde restant du contrat propriétaire ({$remaining})."
                    );
                }

                // La taxe journalière est celle que le contrat a figée à sa création.
                $data['net_amount'] = $data['amount'] - (float) ($vehicleContract->daily_tax ?? 0);
            }
        }
    }
}
