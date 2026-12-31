<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Data\DashboardTodoData;
use App\Shared\Support\BeninDate;

/**
 * Les agents à traiter : les demandes de pause, et les débuts prévus à confirmer, jour même
 * compris (le rappel du matin, lui, n'envoie que les débuts déjà passés).
 */
final class ListWorkforceTodos
{
    /** @return list<DashboardTodoData> */
    public function __invoke(User $viewer): array
    {
        return [
            ...($viewer->can('view-leave-requests') && $viewer->can('approve-leave-requests') ? $this->leaveRequests() : []),
            ...($viewer->can('view-contracts') && $viewer->can('edit-contracts') ? $this->startsToConfirm() : []),
        ];
    }

    /** @return list<DashboardTodoData> une seule ligne, avec les noms */
    private function leaveRequests(): array
    {
        $requests = LeaveRequest::query()->pending()->with('driver.user:id,name')->orderBy('created_at')->orderBy('id')->get();

        return $requests->isEmpty() ? [] : [new DashboardTodoData('leave_requests',
            label: $requests->map(fn (LeaveRequest $request) => $request->driver?->user?->name)->filter()->unique()->implode(', '),
            count: $requests->count(),
        )];
    }

    /** @return list<DashboardTodoData> */
    private function startsToConfirm(): array
    {
        return DriverContract::query()->with('driver.user:id,name')
            ->where('status', 'active')->whereNull('start_confirmed_at')->where('start_date', '<=', BeninDate::today())
            ->orderBy('start_date')->orderBy('id')->get()
            ->map(fn (DriverContract $contract) => new DashboardTodoData('driver_start',
                targetId: $contract->id,
                label: $contract->driver?->user?->name,
                at: $contract->start_date->toDateString(),
            ))->all();
    }
}
