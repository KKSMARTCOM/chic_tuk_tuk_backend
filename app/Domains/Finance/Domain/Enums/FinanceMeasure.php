<?php

namespace App\Domains\Finance\Domain\Enums;

use App\Domains\Identity\Domain\Models\User;

/**
 * Les quatre montants du tableau de bord, dans l'ordre de l'écran, et qui peut les lire.
 */
enum FinanceMeasure: string
{
    case ContractPayments = 'contract_payments';
    case Commissions = 'commissions';
    case Rides = 'rides';
    case Disbursements = 'disbursements';

    private const MONEY_PERMISSIONS = ['view-payments', 'view-commissions', 'view-disbursements'];

    /**
     * Le prix des courses demande de voir les réservations ET l'argent : `view-bookings` seule
     * ouvre les courses, pas leur total.
     */
    public function allowedFor(User $user): bool
    {
        return match ($this) {
            self::ContractPayments => $user->can('view-payments'),
            self::Commissions => $user->can('view-commissions'),
            self::Rides => $user->can('view-bookings') && $user->canAny(self::MONEY_PERMISSIONS),
            self::Disbursements => $user->can('view-disbursements'),
        };
    }

    /** Ce que compte le montant lui-même. */
    public function series(): FinanceSeries
    {
        return match ($this) {
            self::ContractPayments => FinanceSeries::ContractPayments,
            self::Commissions => FinanceSeries::PaidCommissions,
            self::Rides => FinanceSeries::Rides,
            self::Disbursements => FinanceSeries::Disbursements,
        };
    }

    /**
     * Ce qu'on compare au montant : ce qui était à encaisser, ce qui a été généré, d'où viennent
     * les courses, ce qui était à verser.
     *
     * @return array<string, FinanceSeries> par clé de la réponse
     */
    public function views(): array
    {
        return match ($this) {
            self::ContractPayments => ['pending' => FinanceSeries::PendingContractPayments],
            self::Commissions => ['generated' => FinanceSeries::GeneratedCommissions],
            self::Rides => ['simple' => FinanceSeries::SimpleRides, 'subscription' => FinanceSeries::SubscriptionRides],
            self::Disbursements => ['net' => FinanceSeries::NetStatements],
        };
    }

    /** Les versements suivent les fiches de rémunération : ils ne se lisent que par mois entiers. */
    public function isMonthly(): bool
    {
        return $this === self::Disbursements;
    }
}
