<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Data\DashboardTodoData;
use App\Shared\Support\BeninDate;

/**
 * Les véhicules à traiter : ceux qui attendent un nouvel agent, et les contrats propriétaires dont
 * les deux cumuls sont atteints.
 */
final class ListFleetTodos
{
    /** @return list<DashboardTodoData> */
    public function __invoke(User $viewer): array
    {
        return [
            ...($viewer->can('create-drivers') && $viewer->can('view-vehicles') ? $this->immobilized() : []),
            ...($viewer->can('view-contracts') && $viewer->can('edit-contracts') ? $this->toSettle() : []),
        ];
    }

    /** @return list<DashboardTodoData> les plus longs arrêts d'abord */
    private function immobilized(): array
    {
        return VehiclePause::query()->with('vehicle:id,vehicle_number')
            ->whereNull('end_date')->where('reason_type', 'agent_change')->where('start_date', '<=', BeninDate::today())
            // Un agent déjà prévu, ou un agent qui le conduit en interne : il n'y a personne à chercher.
            ->whereHas('vehicleContract', fn ($contract) => $contract->where('status', 'active')
                ->whereDoesntHave('provisionalDriverContract')->whereDoesntHave('activeInternalAssignment'))
            ->orderBy('start_date')->orderBy('id')->get()
            ->map(fn (VehiclePause $pause) => new DashboardTodoData('vehicle_immobilized', 'medium',
                targetId: $pause->vehicle_id,
                label: $pause->vehicle->vehicle_number,
                count: LeaveRequest::countBusinessDays($pause->start_date, BeninDate::startOfToday()),
            ))->all();
    }

    /** @return list<DashboardTodoData> */
    private function toSettle(): array
    {
        return VehicleContract::query()->readyToSettle()->with('vehicle:id,vehicle_number')->get()
            ->sortBy('vehicle.vehicle_number', SORT_NATURAL)->values()
            ->map(fn (VehicleContract $contract) => new DashboardTodoData('contract_to_settle',
                targetId: $contract->id,
                label: $contract->vehicle->vehicle_number,
            ))->all();
    }
}
