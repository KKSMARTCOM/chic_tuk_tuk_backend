<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\ContractMonthCalculator;
use App\Domains\Fleet\Application\Data\AdminDashboardPreparationData;
use App\Domains\Fleet\Application\Data\AdminDashboardVehicleContractData;
use App\Domains\Fleet\Application\Data\AdminDashboardVehicleData;
use App\Domains\Fleet\Application\Data\AdminDashboardVehicleDayData;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Fleet\Domain\Rules\RecentVehicleDays;
use App\Domains\Fleet\Domain\Rules\VehicleOwnerState;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Data\NamedLinkData;
use App\Shared\Support\BeninDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tous les véhicules du tableau de bord, avec leur état présent, leurs dix derniers jours ouvrés et
 * l'avancement de leur contrat.
 *
 * ⚠️ Tout se charge d'avance, en un nombre fixe de requêtes : la carte montre un véhicule à la fois
 * mais les reçoit tous.
 */
final class ListDashboardVehicles
{
    /** @return list<AdminDashboardVehicleData> */
    public function __invoke(User $viewer): array
    {
        $vehicles = Vehicle::query()
            ->with([
                'owner:id,name',
                'liveVehicleContract.preparationSteps', 'liveVehicleContract.owner:id,name',
                'liveVehicleContract.activeInternalAssignment.driver.user:id,name',
                'activeDriverContract.driver.user:id,name', 'activeDriverContract.vehicleContract.owner:id,name',
                'activeDriverContract.vehicleContract.activeInternalAssignment.driver.user:id,name',
            ])
            ->get()
            ->sortBy('vehicle_number', SORT_NATURAL)->values();

        // Le contrat montré : le vivant, ou le soldé sur lequel l'agent roule encore.
        $contracts = $vehicles->mapWithKeys(fn (Vehicle $vehicle) => [$vehicle->id => $vehicle->liveVehicleContract ?? $this->settledButRunning($vehicle)])->filter();
        $started = $contracts->where('status', '!=', 'pending');
        $facts = [
            'pauses' => $this->pauses($started),
            'months' => ContractMonthCalculator::workedMonthsFor($started->values()),
            'starts' => $this->starts($started),
            ...($viewer->can('view-payments') ? $this->payments($started) : ['byDay' => null, 'pending' => null]),
        ];

        return $vehicles
            ->filter(fn (Vehicle $vehicle) => $vehicle->is_active || $contracts->has($vehicle->id))
            ->map(fn (Vehicle $vehicle) => $this->present($viewer, $vehicle, $contracts->get($vehicle->id), $facts))
            ->values()->all();
    }

    private function settledButRunning(Vehicle $vehicle): ?VehicleContract
    {
        $contract = $vehicle->activeDriverContract?->vehicleContract;

        return $contract?->status === 'completed' ? $contract : null;
    }

    /** @param  array<string, mixed>  $facts */
    private function present(User $viewer, Vehicle $vehicle, ?VehicleContract $contract, array $facts): AdminDashboardVehicleData
    {
        $today = BeninDate::today();
        $running = $contract !== null && $contract->status !== 'pending';
        $stops = $running ? $facts['pauses']->get($contract->id, collect()) : collect();
        $open = $stops->first(fn (object $stop) => $stop->pause !== null && $stop->end === null && $stop->start <= $today);
        $internal = $contract?->activeInternalAssignment;
        $driverContract = $vehicle->activeDriverContract;
        $owner = $contract?->owner ?? $vehicle->owner;
        $driver = $internal ? $internal->driver : $driverContract?->driver;

        return new AdminDashboardVehicleData(
            id: $vehicle->id,
            vehicleNumber: (string) $vehicle->vehicle_number,
            state: match (true) {
                $contract === null => 'none',
                ! $running => 'pending',
                default => VehicleOwnerState::of($open?->pause),
            },
            driver: $driver ? new NamedLinkData($viewer->can('view-drivers') ? $driver->id : null, $driver->user->name ?? '—') : null,
            driverSince: ($internal ?? $driverContract)?->start_date?->toDateString(),
            driverPlanned: $internal === null && $driverContract !== null && $driverContract->isProvisional(),
            internal: $internal !== null,
            owner: $owner ? new NamedLinkData($viewer->can('view-owners') ? $owner->id : null, $owner->name) : null,
            days: $running && $internal === null && $facts['byDay'] !== null ? $this->days($contract, $stops, $facts) : null,
            pendingAmount: $facts['pending'] === null ? null : round((float) ($facts['pending'][$contract?->id] ?? 0), 2),
            stoppedDays: $open ? LeaveRequest::countBusinessDays($open->pause->start_date, BeninDate::startOfToday()) : null,
            contract: $contract ? new AdminDashboardVehicleContractData(
                id: $viewer->can('view-contracts') ? $contract->id : null,
                months: (int) $contract->contract_months,
                workedMonths: $facts['months'][$contract->id] ?? 0,
                settled: $contract->status === 'completed',
            ) : null,
            preparation: $contract !== null && ! $running ? new AdminDashboardPreparationData(
                done: $contract->preparationSteps->whereNotNull('done_on')->count(),
                total: $contract->preparationSteps->count(),
            ) : null,
        );
    }

    /**
     * @param  Collection<int, object>  $stops
     * @param  array<string, mixed>  $facts
     * @return list<AdminDashboardVehicleDayData>
     */
    private function days(VehicleContract $contract, Collection $stops, array $facts): array
    {
        $today = BeninDate::today();
        $startedOn = $facts['starts'][$contract->id] ?? null;
        $statuses = $facts['byDay']->get($contract->id, collect());
        // Le paiement du jour naît à 23 h 30 : avant, aujourd'hui n'a rien à dire, sauf à l'arrêt.
        $todayState = RecentVehicleDays::state($today, $startedOn, $stops, $statuses->get($today, []));
        $withToday = ! in_array($todayState, ['missing', 'not_started'], true) && ! BeninDate::startOfToday()->isWeekend();

        return array_map(
            fn (string $day) => new AdminDashboardVehicleDayData($day, RecentVehicleDays::state($day, $startedOn, $stops, $statuses->get($day, []))),
            RecentVehicleDays::window($today, $withToday),
        );
    }

    /**
     * Les arrêts qui touchent les derniers jours : pauses du véhicule, et pauses de ses agents saisies
     * après coup, qui n'ont pas de pause véhicule.
     *
     * @param  Collection<string, VehicleContract>  $contracts
     * @return Collection<string, Collection<int, object>> par contrat propriétaire
     */
    private function pauses(Collection $contracts): Collection
    {
        $ids = $contracts->pluck('id');
        $since = RecentVehicleDays::window(BeninDate::today(), false)[0];
        $recent = fn (Builder $query, string $table = '') => $query->where(fn (Builder $q) => $q->whereNull($table.'end_date')->orWhere($table.'end_date', '>=', $since));

        $pauses = $recent(VehiclePause::query()->whereIn('vehicle_contract_id', $ids))->get()
            ->map(fn (VehiclePause $pause) => (object) [
                'contract' => $pause->vehicle_contract_id, 'start' => $pause->start_date->toDateString(),
                'end' => $pause->end_date?->toDateString(), 'reason' => $pause->reason_type, 'pause' => $pause,
            ]);
        $leaves = $recent(LeaveRequest::query()
            ->join('driver_contracts', 'driver_contracts.id', '=', 'leave_requests.driver_contract_id')
            ->whereIn('driver_contracts.vehicle_contract_id', $ids)
            ->whereIn('leave_requests.status', ['ongoing', 'completed']), 'leave_requests.')
            ->get(['driver_contracts.vehicle_contract_id', 'leave_requests.start_date', 'leave_requests.end_date'])
            ->map(fn (LeaveRequest $leave) => (object) [
                'contract' => $leave->vehicle_contract_id, 'start' => $leave->start_date->toDateString(),
                'end' => $leave->end_date?->toDateString(), 'reason' => 'agent_leave', 'pause' => null,
            ]);

        return $pauses->concat($leaves)->groupBy('contract');
    }

    /**
     * Le premier jour où un agent a roulé sous chaque contrat.
     *
     * @param  Collection<string, VehicleContract>  $contracts
     * @return Collection<string, string>
     */
    private function starts(Collection $contracts): Collection
    {
        return DriverContract::query()->effective()->whereIn('vehicle_contract_id', $contracts->pluck('id'))
            ->groupBy('vehicle_contract_id')->selectRaw('vehicle_contract_id, min(start_date) as first_day')
            ->toBase()->pluck('first_day', 'vehicle_contract_id');
    }

    /**
     * @param  Collection<string, VehicleContract>  $contracts
     * @return array{byDay: Collection<string, Collection<string, list<string>>>, pending: Collection<string, string>}
     */
    private function payments(Collection $contracts): array
    {
        $query = Payment::query()->where('payment_type', 'contract')->whereIn('vehicle_contract_id', $contracts->pluck('id'))->toBase();

        return [
            'byDay' => (clone $query)
                ->whereBetween('payment_date', [RecentVehicleDays::window(BeninDate::today(), false)[0], BeninDate::today()])
                ->get(['vehicle_contract_id', 'payment_date', 'status'])
                ->groupBy('vehicle_contract_id')
                ->map(fn (Collection $rows) => $rows->groupBy(fn (object $row) => substr($row->payment_date, 0, 10))->map(fn (Collection $day) => $day->pluck('status')->all())),
            'pending' => (clone $query)->where('status', 'pending')
                ->groupBy('vehicle_contract_id')->selectRaw('vehicle_contract_id, sum(amount) as total')->pluck('total', 'vehicle_contract_id'),
        ];
    }
}
