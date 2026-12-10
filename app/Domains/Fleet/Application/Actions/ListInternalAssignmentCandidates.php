<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Application\Data\InternalAssignmentCandidateData;
use App\Domains\Workforce\Domain\Models\Driver;

/** Les agents qu'on peut affecter en interne : compte actif, sans contrat agent actif ni affectation ouverte. */
final class ListInternalAssignmentCandidates
{
    /** @return list<InternalAssignmentCandidateData> triés par nom, sans casse */
    public function __invoke(): array
    {
        return Driver::query()
            ->with('user')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))
            ->whereDoesntHave('driverContracts', fn ($q) => $q->where('status', 'active'))
            ->whereDoesntHave('internalAssignments', fn ($q) => $q->whereNull('end_date'))
            ->get()
            ->sortBy(fn (Driver $driver) => mb_strtolower((string) $driver->user?->name))
            ->map(fn (Driver $driver) => new InternalAssignmentCandidateData($driver->id, $driver->user?->name, $driver->user?->phone))
            ->values()
            ->all();
    }
}
