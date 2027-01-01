<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\FilterOptionData;
use App\Shared\Data\FilterOptionsData;
use App\Shared\Http\CollectionList;

/**
 * Tous les agents, par nom, pour le menu « Agent » des listes ; comptes désactivés compris. Le véhicule et
 * l'état du compte ne vont qu'à qui lit déjà les agents ou les paiements.
 */
final class ListDriverFilterOptions
{
    public function __invoke(User $viewer): FilterOptionsData
    {
        $withHint = $viewer->can('view-drivers') || $viewer->can('view-payments');

        return new FilterOptionsData(Driver::query()
            ->whereHas('user')
            ->with(['user:id,name,is_active', 'activeDriverContract.vehicle:id,vehicle_number'])
            ->get()
            ->sortBy(fn (Driver $driver) => CollectionList::plain($driver->user->name))
            ->map(fn (Driver $driver) => new FilterOptionData(
                id: $driver->id,
                label: $driver->user->name,
                hint: match (true) {
                    ! $withHint => null,
                    ! $driver->user->is_active => 'Compte inactif',
                    default => $driver->activeDriverContract?->vehicle?->vehicle_number,
                },
            ))
            ->values()->all());
    }
}
