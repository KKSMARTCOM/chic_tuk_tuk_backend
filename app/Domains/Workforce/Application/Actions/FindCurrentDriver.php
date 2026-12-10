<?php

namespace App\Domains\Workforce\Application\Actions;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Http\ApiException;

/**
 * L'agent du compte connecté.
 *
 * Un profil `driver` sans ligne `drivers` est une incohérence de données, pas une
 * panne : le chemin Blade redirigeait avec « Profil Agent non trouvé », l'API répond
 * 409 — même choix que pour les courses de l'agent.
 */
final class FindCurrentDriver
{
    public function __invoke(?User $user): Driver
    {
        $driver = $user?->driver;

        if (! $driver) {
            throw new ApiException(
                409,
                'DRIVER_PROFILE_MISSING',
                'Votre compte agent est incomplet. Contactez un administrateur.'
            );
        }

        return $driver;
    }
}
