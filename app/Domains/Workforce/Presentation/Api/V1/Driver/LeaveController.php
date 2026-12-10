<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Driver;

use App\Domains\Workforce\Application\Actions\FindCurrentDriver;
use App\Domains\Workforce\Application\Actions\ListDriverLeaves;
use App\Domains\Workforce\Application\Actions\RequestLeave;
use App\Domains\Workforce\Application\Data\DriverLeavesData;
use App\Domains\Workforce\Application\Data\LeaveRequestData;
use App\Domains\Workforce\Application\Data\RequestLeaveData;
use App\Domains\Workforce\Application\Journal\WorkforceJournal;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** Les pauses de l'espace agent. */
#[Group('Workforce — Agent')]
final class LeaveController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `WorkforceJournal`. */
    public function __construct(private readonly WorkforceJournal $journal) {}

    public function index(Request $request, ListDriverLeaves $list, FindCurrentDriver $currentDriver): DriverLeavesData
    {
        return $this->guard($request, 'la lecture des pauses',
            'Vos pauses n\'ont pas pu être chargées. Réessayez.', 'DRIVER_LEAVES_FAILED',
            fn () => $list($currentDriver($request->user())));
    }

    #[Created]
    public function store(
        Request $request,
        RequestLeaveData $data,
        RequestLeave $requestLeave,
        FindCurrentDriver $currentDriver,
    ): LeaveRequestData {
        return $this->guard($request, 'la demande de pause',
            'Votre demande n\'a pas pu être envoyée. Réessayez.', 'DRIVER_LEAVE_REQUEST_FAILED',
            function () use ($request, $data, $requestLeave, $currentDriver) {
                $leave = $requestLeave($currentDriver($request->user()), $data->startDate, $data->requestedDays);
                $this->journal->leaveRequested($leave);

                return LeaveRequestData::fromModel($leave)->created();
            });
    }
}
