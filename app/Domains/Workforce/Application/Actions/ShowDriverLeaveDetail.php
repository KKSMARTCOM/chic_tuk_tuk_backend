<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Data\AdminDriverLeaveDetailData;
use App\Domains\Workforce\Domain\Models\Driver;

/** Le dossier de pauses d'un agent, vu de l'administration. */
final class ShowDriverLeaveDetail
{
    public function __invoke(string $driverId): AdminDriverLeaveDetailData
    {
        $driver = Driver::with(['user', 'activeDriverContract'])->findOrFail($driverId);

        return AdminDriverLeaveDetailData::fromModel($driver);
    }
}
