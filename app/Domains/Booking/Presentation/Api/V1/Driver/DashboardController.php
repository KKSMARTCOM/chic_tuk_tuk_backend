<?php

namespace App\Domains\Booking\Presentation\Api\V1\Driver;

use App\Domains\Booking\Application\Actions\BuildDriverDashboard;
use App\Domains\Booking\Application\Data\DriverDashboardData;
use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** GET /driver/dashboard — un contrôleur invocable, une seule action. */
#[Group('Booking — Agent')]
final class DashboardController
{
    use GuardsInternalFailures;

    /**
     * Le tableau de bord de l'agent.
     *
     * `409 DRIVER_PROFILE_MISSING` : le compte n'a pas de fiche agent.
     */
    public function __invoke(Request $request, BuildDriverDashboard $build): DriverDashboardData
    {
        return $this->guard($request, 'le tableau de bord agent', 'Votre tableau de bord n\'a pas pu être chargé. Réessayez.', 'DRIVER_DASHBOARD_FAILED', function () use ($request, $build) {
            $driver = $request->user()?->driver;

            if (! $driver) {
                throw new ApiException(
                    409,
                    'DRIVER_PROFILE_MISSING',
                    'Votre compte agent est incomplet. Contactez un administrateur.',
                );
            }

            return DriverDashboardData::fromStats($build($driver), $driver->id);
        });
    }
}
