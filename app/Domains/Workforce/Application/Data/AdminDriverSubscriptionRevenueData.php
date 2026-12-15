<?php

namespace App\Domains\Workforce\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Le cadre « Revenus abonnements » du dossier agent —
 * `ComputeDriverSubscriptionRevenue`.
 */
final class AdminDriverSubscriptionRevenueData extends BaseData
{
    public function __construct(
        public float $totalDue,
        public float $totalPaid,
        public float $balanceDue,
        public float $unallocatedPaid,
        /** @var array<int, AdminDriverSubscriptionRevenueItemData> */
        public array $subscriptions,
    ) {}

    public static function fromArray(array $revenue): self
    {
        return new self(
            totalDue: $revenue['total_due'],
            totalPaid: $revenue['total_paid'],
            balanceDue: $revenue['balance_due'],
            unallocatedPaid: $revenue['unallocated_paid'],
            subscriptions: $revenue['subscriptions']->map(fn (array $s) => new AdminDriverSubscriptionRevenueItemData(
                subscriptionId: $s['subscription_id'],
                bookingNumber: $s['booking_number'],
                clientName: $s['client_name'],
                bookingsCount: $s['bookings_count'],
                amount: (float) $s['amount'],
                paid: (float) $s['paid'],
                balanceDue: (float) $s['balance_due'],
            ))->values()->all(),
        );
    }
}
