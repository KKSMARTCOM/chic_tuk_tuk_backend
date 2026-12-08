<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Models\Vehicle;

/**
 * Le véhicule visé, à condition qu'il appartienne au propriétaire.
 *
 * ⚠️ Unique endroit où la règle de propriété de l'espace propriétaire est écrite. Toute
 * lecture qui prend un identifiant de véhicule DOIT passer par ici.
 *
 * `findOrFail` produit une ModelNotFoundException, rendue en 404 NOT_FOUND. C'est
 * délibérément un 404 et non le 403 du chemin Blade, dont le message
 * « Ce véhicule ne vous appartient pas » confirme au passant que le véhicule existe.
 */
final class FindOwnedVehicle
{
    public function __invoke(string $ownerId, string $vehicleId): Vehicle
    {
        return Vehicle::query()
            ->where('owner_id', $ownerId)
            ->findOrFail($vehicleId);
    }
}
