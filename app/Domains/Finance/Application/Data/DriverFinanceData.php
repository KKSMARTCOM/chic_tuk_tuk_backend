<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Situation financière privée de l'agent connecté. */
final class DriverFinanceData extends BaseData
{
    /**
     * @param  array<int, DriverSubscriptionFinanceData>  $subscriptions
     */
    public function __construct(
        public float $uniqueBookingEarnings,
        public float $commissionDue,
        public float $commissionPaid,
        public float $commissionBalance,
        public float $subscriptionDue,
        public float $subscriptionPaid,
        public float $subscriptionBalance,
        public float $unallocatedSubscriptionPaid,
        public array $subscriptions,
        public DriverPaymentHistoryPageData $paymentHistory,
    ) {}
}
