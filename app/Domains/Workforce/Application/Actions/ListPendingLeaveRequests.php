<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Data\AdminLeaveRequestData;
use App\Domains\Workforce\Domain\Models\LeaveRequest;

/** La file des demandes de pause à traiter, la plus récente en tête. */
final class ListPendingLeaveRequests
{
    /** @return list<AdminLeaveRequestData> */
    public function __invoke(): array
    {
        return LeaveRequest::with(['driver.user', 'driver.activeDriverContract'])
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (LeaveRequest $request) => AdminLeaveRequestData::fromModel($request))
            ->values()
            ->all();
    }
}
