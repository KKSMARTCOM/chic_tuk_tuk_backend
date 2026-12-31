<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Identity\Domain\Models\User;
use App\Shared\Data\FilterOptionData;
use App\Shared\Data\FilterOptionsData;
use App\Shared\Http\CollectionList;

/** Tous les propriétaires, par nom, pour le menu « Propriétaire » des listes ; comptes désactivés compris. */
final class ListOwnerFilterOptions
{
    public function __invoke(): FilterOptionsData
    {
        return new FilterOptionsData(User::query()
            ->where('profil', 'owner')
            ->with('vehicles:id,owner_id,vehicle_number')
            ->get(['id', 'name', 'is_active'])
            ->sortBy(fn (User $owner) => CollectionList::plain($owner->name))
            ->map(fn (User $owner) => new FilterOptionData(
                id: $owner->id,
                label: $owner->name,
                hint: $owner->is_active ? ($owner->vehicles->pluck('vehicle_number')->sort()->implode(', ') ?: null) : 'Compte inactif',
            ))
            ->values()->all());
    }
}
