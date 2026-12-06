<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\BuildAdminDashboard;
use App\Domains\Booking\Application\Data\AdminDashboardData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Le tableau de bord de l'administration.
 *
 * Les pannes imprévues passent par la garde partagée (`GuardsInternalFailures`).
 */
#[Group('Booking — Admin')]
final class DashboardController
{
    use GuardsInternalFailures;

    /**
     * Le tableau de bord de l'administration.
     */
    public function __invoke(Request $request, BuildAdminDashboard $construire): AdminDashboardData
    {
        return $this->guard($request, 'la lecture du tableau de bord admin', 'Le tableau de bord n\'a pas pu être chargé. Réessayez.', 'ADMIN_DASHBOARD_FAILED',
            fn () => AdminDashboardData::fromStats($construire()));
    }
}
