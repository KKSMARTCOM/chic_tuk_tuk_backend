<?php

namespace App\Domains\Finance\Presentation\Api\V1\Driver;

use App\Domains\Finance\Application\Actions\BuildDriverFinanceOverview;
use App\Domains\Finance\Application\Data\DriverFinanceData;
use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;

/** GET /driver/finance — situation financière de l'agent authentifié. */
#[Group('Finance — Agent')]
final class FinanceController
{
    use GuardsInternalFailures;

    /**
     * La situation financière de l'agent connecté.
     *
     * Gains des courses, commissions dues et payées, revenu d'abonnement, et ses paiements validés
     * de commission et d'abonnement, 20 par page, du plus récent au plus ancien.
     *
     * `409 DRIVER_PROFILE_MISSING` : le compte n'a pas de fiche agent.
     */
    #[QueryParameter('page', 'Numéro de page des paiements.', type: 'int', default: 1)]
    public function __invoke(Request $request, BuildDriverFinanceOverview $build): DriverFinanceData
    {
        return $this->guard($request, 'la situation financière de l\'agent',
            'Votre situation financière n\'a pas pu être chargée. Réessayez.', 'DRIVER_FINANCE_FAILED',
            function () use ($request, $build) {
                $driver = $request->user()?->driver;
                if (! $driver) {
                    throw new ApiException(409, 'DRIVER_PROFILE_MISSING', 'Votre compte agent est incomplet. Contactez un administrateur.');
                }

                return $build($driver, max(1, $request->integer('page', 1)));
            });
    }
}
