<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\AdminPaymentSubscriptionOptionData;
use App\Domains\Workforce\Domain\Models\Driver;

/** Les abonnements ayant un revenu acquis, pour le formulaire admin de paiement. */
final class ListDriverSubscriptionPaymentOptions
{
    public function __construct(private readonly ComputeDriverSubscriptionRevenue $subscriptionRevenue) {}

    /** @return array<int, AdminPaymentSubscriptionOptionData> */
    public function __invoke(string $driverId): array
    {
        $driver = Driver::findOrFail($driverId);

        return ($this->subscriptionRevenue)($driver->id)['subscriptions']
            ->filter(fn (array $subscription) => $subscription['balance_due'] > 0)
            ->map(fn (array $subscription) => new AdminPaymentSubscriptionOptionData(
                subscriptionBookingId: $subscription['subscription_id'],
                bookingNumber: $subscription['booking_number'],
                clientName: $subscription['client_name'],
                balanceDue: (float) $subscription['balance_due'],
            ))
            ->values()
            ->all();
    }
}
