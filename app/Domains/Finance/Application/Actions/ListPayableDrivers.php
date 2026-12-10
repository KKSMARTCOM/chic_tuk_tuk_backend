<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\AdminPaymentDriverOptionData;
use App\Domains\Workforce\Domain\Models\Driver;

/**
 * Les agents proposés au formulaire de paiement : ceux qui ont un contrat actif, comme
 * `Admin\PaymentController::create()`. Pour un paiement de CONTRAT (`$type = 'contract'`),
 * tous ceux qui en ont eu un, démissionnaires compris (2026-10-01).
 */
final class ListPayableDrivers
{
    public function __construct(private readonly ComputeDriverSubscriptionRevenue $subscriptionRevenue) {}

    /** @return array<int, AdminPaymentDriverOptionData> */
    public function __invoke(?string $type = null): array
    {
        $drivers = Driver::query()
            ->when($type === 'contract', fn ($query) => $query->whereHas('driverContracts'))
            ->when($type !== 'contract' && $type !== 'subscription_revenue',
                fn ($query) => $query->whereHas('driverContracts', fn ($q) => $q->where('status', 'active')))
            ->with(['user', 'activeDriverContract.vehicle', 'driverContracts.vehicle'])
            ->get()
            ->sortBy(fn (Driver $driver) => $driver->user?->name)
            ->when($type === 'subscription_revenue', fn ($items) => $items->filter(
                fn (Driver $driver) => ($this->subscriptionRevenue)($driver->id)['balance_due'] > 0,
            ))
            ->map(fn (Driver $driver) => AdminPaymentDriverOptionData::fromModel($driver))
            ->values()
            ->all();

        return $drivers;
    }
}
