<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\ListDashboardVehicles;
use App\Domains\Fleet\Application\Data\AdminDashboardVehicleData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Les véhicules sur le tableau de bord de l'administration.
 */
#[Group('Fleet — Admin')]
final class VehicleDashboardController
{
    use GuardsInternalFailures;

    /**
     * Les véhicules du tableau de bord.
     *
     * Tous les véhicules en service ou sous contrat, par numéro, avec leur état présent. `days` porte
     * les dix derniers jours ouvrés ; aujourd'hui n'y entre qu'une fois son paiement né, à 23 h 30, ou
     * si le véhicule est à l'arrêt. Un contrat soldé dont l'agent roule encore reste affiché, avec
     * `settled`.
     *
     * Les paiements demandent aussi `view-payments` ; sans elle, `days` et `pending_amount` valent
     * `null`.
     *
     * @return AdminDashboardVehicleData[]
     */
    public function __invoke(Request $request, ListDashboardVehicles $list): array
    {
        return $this->guard($request, 'la lecture des véhicules du tableau de bord', 'Les véhicules n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_VEHICLES_FAILED',
            fn () => $list($request->user()));
    }
}
