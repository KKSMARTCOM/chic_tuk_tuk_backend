<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\FilterOptionData;
use App\Shared\Data\FilterOptionsData;
use App\Shared\Http\CollectionList;

/** Tous les agents, par nom, pour le menu « Agent » des listes ; comptes désactivés compris. */
final class ListDriverFilterOptions
{
    public function __invoke(): FilterOptionsData
    {
        return new FilterOptionsData(Driver::query()
            ->whereHas('user')
            ->with(['user:id,name,is_active', 'activeDriverContract.vehicle:id,vehicle_number'])
            ->get()
            ->sortBy(fn (Driver $driver) => CollectionList::plain($driver->user->name))
            ->map(fn (Driver $driver) => new FilterOptionData(
                id: $driver->id,
                label: $driver->user->name,
                hint: $driver->user->is_active ? $driver->activeDriverContract?->vehicle?->vehicle_number : 'Compte inactif',
            ))
            ->values()->all());
    }
}
