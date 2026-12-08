<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\OwnerStatementData;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\Vehicle;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Les fiches validées d'un véhicule du propriétaire, la plus récente d'abord (2026-09-30). */
final class ListOwnerVehicleStatements
{
    /** @return list<OwnerStatementData> */
    public function __invoke(string $ownerId, string $vehicleId): array
    {
        // Interrupteur éteint : 404, comme une fiche qui n'existe pas (2026-10-02).
        if (! RemunerationStatement::visibleToOwners()) {
            throw (new ModelNotFoundException)->setModel(RemunerationStatement::class);
        }
        $vehicle = Vehicle::query()->where('owner_id', $ownerId)->findOrFail($vehicleId);

        return RemunerationStatement::query()
            ->whereHas('contract', fn ($q) => $q->where('vehicle_id', $vehicle->id))
            ->where('status', 'validated')
            ->orderByDesc('month')
            ->get()
            ->map(fn (RemunerationStatement $s) => OwnerStatementData::fromModel($s))
            ->values()
            ->all();
    }
}
