<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Application\Data\AdminOwnerOptionData;
use App\Domains\Identity\Domain\Models\User;

/**
 * Les propriétaires proposés au sélecteur « Nouveau contrat » de la création/édition
 * d'agent — ex-Admin\DriverController::create(), bloc `$owners`/`$ownerVehicles`.
 */
final class ListOwnersForNewContract
{
    /** @return array<int, AdminOwnerOptionData> */
    public function __invoke(): array
    {
        // Un véhicule en attente n'est proposé qu'une fois toutes ses étapes faites, l'arrivée
        // exceptée (2026-12-09).
        $offered = fn ($q) => $q->where('is_active', true)
            ->whereDoesntHave('activeDriverContract')
            ->whereDoesntHave('liveVehicleContract', fn ($live) => $live->where('status', 'pending')
                ->whereHas('preparationSteps', fn ($step) => $step->where('is_agent_arrival', false)->whereNull('done_on')));

        $owners = User::whereHas('roles', fn ($q) => $q->where('name', 'proprietaire'))
            ->where('is_active', true)
            ->whereHas('vehicles', $offered)
            ->with(['vehicles' => fn ($q) => $offered($q)->with('activeVehicleContract')])
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return $owners->map(fn (User $owner) => AdminOwnerOptionData::fromModel($owner))->all();
    }
}
