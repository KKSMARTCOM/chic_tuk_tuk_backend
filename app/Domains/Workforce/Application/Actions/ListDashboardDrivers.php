<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Application\Actions\ListDriverBalances;
use App\Domains\Finance\Application\Actions\SumDriverPeriod;
use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Data\AdminDashboardDriverData;
use App\Domains\Workforce\Application\Data\AdminDashboardDriversData;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Data\NamedLinkData;
use App\Shared\Support\BeninDate;
use App\Shared\Support\Period;

/**
 * Les agents dont le compte est actif, avec leur état présent et leurs chiffres : courses et
 * commissions payées sur la période, commissions dues et paiements en attente à ce jour.
 *
 * Tout se lit en sommes groupées, en un nombre fixe de requêtes.
 */
final class ListDashboardDrivers
{
    public function __construct(
        private readonly SumDriverPeriod $sums,
        private readonly ListDriverBalances $balances,
    ) {}

    public function __invoke(User $viewer, Period $period): AdminDashboardDriversData
    {
        $canSee = [
            'rides' => $viewer->can('view-bookings'),
            'rides_amount' => FinanceMeasure::Rides->allowedFor($viewer),
            'commissions' => $viewer->can('view-commissions'),
            'payments' => $viewer->can('view-payments'),
        ];
        $rides = $canSee['rides'] ? $this->sums->rides($period) : collect();
        $paid = $canSee['commissions'] ? $this->sums->paidCommissions($period) : collect();
        $balances = $canSee['commissions'] || $canSee['payments'] ? ($this->balances)() : [];
        $onTrip = Booking::query()->where('status', 'in_progress')->whereNotNull('driver_id')->pluck('driver_id')->flip();
        $paused = LeaveRequest::query()->ongoing()->where('start_date', '<=', BeninDate::today())->pluck('driver_id')->flip();
        $canOpenVehicle = $viewer->can('view-vehicles');

        $drivers = Driver::query()
            ->whereHas('user', fn ($user) => $user->where('is_active', true)->where('profil', 'driver'))
            ->with(['user:id,name', 'activeDriverContract.vehicle:id,vehicle_number', 'activeInternalAssignment.vehicleContract.vehicle:id,vehicle_number'])
            ->get()
            ->sortBy(fn (Driver $driver) => $driver->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(function (Driver $driver) use ($canSee, $rides, $paid, $balances, $onTrip, $paused, $canOpenVehicle) {
                $contract = $driver->activeDriverContract;
                $internal = $driver->activeInternalAssignment;
                $vehicle = $contract?->vehicle ?? $internal?->vehicleContract?->vehicle;
                $balance = $balances[$driver->id] ?? null;

                return new AdminDashboardDriverData(
                    id: $driver->id,
                    name: $driver->user->name,
                    vehicle: $vehicle ? new NamedLinkData($canOpenVehicle ? $vehicle->id : null, $vehicle->vehicle_number) : null,
                    underContract: $contract !== null && ! $contract->isProvisional(),
                    internal: $internal !== null,
                    state: match (true) {
                        $onTrip->has($driver->id) => 'on_trip',
                        $paused->has($driver->id) => 'paused',
                        $internal !== null, $contract !== null && ! $contract->isProvisional() => 'available',
                        $contract !== null => 'planned',
                        default => 'none',
                    },
                    rides: $canSee['rides'] ? (int) ($rides[$driver->id]->rides ?? 0) : null,
                    ridesAmount: $canSee['rides_amount'] ? round((float) ($rides[$driver->id]->total ?? 0), 2) : null,
                    commissionsPaid: $canSee['commissions'] ? round((float) ($paid[$driver->id] ?? 0), 2) : null,
                    commissionsDue: $canSee['commissions'] ? ($balance->commissionsDue ?? 0.0) : null,
                    pendingPayments: $canSee['payments'] ? ($balance->pendingPayments ?? 0.0) : null,
                );
            })->values()->all();

        return new AdminDashboardDriversData($period->from, $period->to, $drivers);
    }
}
