<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Application\Data\AdminFinanceLineData;
use App\Domains\Finance\Domain\Enums\FinanceMeasure;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\CollectionDate;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Support\Period;
use Illuminate\Support\Collection;

/**
 * La liste sous un montant : qui l'a payé, qui le doit. Les plus gros montants d'abord, les lignes
 * à zéro écartées.
 */
final class ListFinanceLines
{
    public function __construct(
        private readonly ListDriverBalances $balances,
        private readonly BuildDisbursementSummary $summary,
    ) {}

    /** @return list<AdminFinanceLineData> */
    public function __invoke(User $viewer, FinanceMeasure $measure, Period $period): array
    {
        return match ($measure) {
            FinanceMeasure::ContractPayments => $this->pendingPayments($viewer),
            FinanceMeasure::Commissions => $this->commissions($viewer, $period),
            FinanceMeasure::Rides => $this->rides($viewer, $period),
            FinanceMeasure::Disbursements => $this->disbursements($viewer),
        };
    }

    /** @return list<AdminFinanceLineData> */
    private function pendingPayments(User $viewer): array
    {
        $balances = collect(($this->balances)())->filter(fn ($balance) => $balance->pendingCount > 0);

        return $this->perDriver($viewer, $balances->keys(), fn (string $id) => [$balances[$id]->pendingCount, $balances[$id]->pendingPayments, null]);
    }

    /** @return list<AdminFinanceLineData> */
    private function commissions(User $viewer, Period $period): array
    {
        $paid = Payment::query()->where('payment_type', 'commission')->where('status', 'completed')
            ->whereRaw(CollectionDate::sql().' BETWEEN ? AND ?', [$period->from, $period->to])
            ->groupBy('driver_id')->selectRaw('driver_id, sum(amount) as total')->pluck('total', 'driver_id');
        $balances = collect(($this->balances)());
        $ids = $balances->filter(fn ($balance) => $balance->commissionsDue > 0)->keys()->merge($paid->keys())->unique();

        return $this->perDriver($viewer, $ids, fn (string $id) => [null, (float) ($paid[$id] ?? 0), $balances[$id]->commissionsDue ?? 0.0]);
    }

    /** @return list<AdminFinanceLineData> */
    private function rides(User $viewer, Period $period): array
    {
        $rides = Booking::query()->where('status', 'completed')->whereNotNull('driver_id')
            ->whereRaw(CompletionDate::sql().' BETWEEN ? AND ?', [$period->from, $period->to])
            ->groupBy('driver_id')->selectRaw('driver_id, count(*) as rides, sum(base_price) as total')
            ->toBase()->get()->keyBy('driver_id');

        return $this->perDriver($viewer, $rides->keys(), fn (string $id) => [(int) $rides[$id]->rides, (float) $rides[$id]->total, null]);
    }

    /**
     * Le reste de chaque contrat, ramené à zéro s'il est trop versé : il ne réduit pas ce que
     * l'agence doit pour un autre véhicule.
     *
     * @return list<AdminFinanceLineData>
     */
    private function disbursements(User $viewer): array
    {
        $contracts = VehicleContract::query()->with(['owner:id,name', 'vehicle:id,vehicle_number'])->get(['id', 'owner_id', 'vehicle_id']);
        $summaries = $this->summary->perContract($contracts->pluck('id'));

        return $contracts->filter(fn (VehicleContract $contract) => $summaries[$contract->id]->outstanding > 0)
            ->groupBy('owner_id')
            ->map(fn (Collection $owed) => new AdminFinanceLineData(
                id: $viewer->can('view-owners') ? $owed->first()->owner_id : null,
                name: $owed->first()->owner->name ?? '—',
                vehicles: $owed->pluck('vehicle.vehicle_number')->filter()->unique()->sort(SORT_NATURAL)->values()->all(),
                count: null,
                amount: round($owed->sum(fn (VehicleContract $contract) => $summaries[$contract->id]->outstanding), 2),
                contractId: $owed->count() === 1 ? $owed->first()->id : null,
            ))
            ->sortBy([['amount', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * @param  Collection<int, string>  $ids
     * @param  \Closure(string): array{?int, float, ?float}  $figures  nombre, montant, dû
     * @return list<AdminFinanceLineData>
     */
    private function perDriver(User $viewer, Collection $ids, \Closure $figures): array
    {
        $canOpen = $viewer->can('view-drivers');

        return Driver::query()->whereIn('id', $ids)
            ->with(['user:id,name', 'activeDriverContract.vehicle:id,vehicle_number', 'activeInternalAssignment.vehicleContract.vehicle:id,vehicle_number'])
            ->get()
            ->map(function (Driver $driver) use ($figures, $canOpen) {
                [$count, $amount, $due] = $figures($driver->id);
                $vehicle = $driver->activeDriverContract?->vehicle ?? $driver->activeInternalAssignment?->vehicleContract?->vehicle;

                return new AdminFinanceLineData(
                    id: $canOpen ? $driver->id : null,
                    name: $driver->user->name ?? '—',
                    vehicles: $vehicle ? [$vehicle->vehicle_number] : [],
                    count: $count,
                    amount: round($amount, 2),
                    due: $due,
                );
            })
            ->sortBy([['due', 'desc'], ['amount', 'desc'], ['name', 'asc']])->values()->all();
    }
}
