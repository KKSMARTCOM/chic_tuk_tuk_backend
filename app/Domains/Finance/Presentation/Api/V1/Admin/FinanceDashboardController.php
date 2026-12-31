<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\BuildFinanceOverview;
use App\Domains\Finance\Application\Actions\FindFirstActivityDay;
use App\Domains\Finance\Application\Data\AdminFinanceOverviewData;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Http\RequestedPeriod;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;

/**
 * L'argent sur le tableau de bord de l'administration.
 */
#[Group('Finance — Admin')]
final class FinanceDashboardController
{
    use GuardsInternalFailures;

    /**
     * Les montants du tableau de bord sur une période.
     *
     * Paiements de contrat encaissés, commissions encaissées, prix des courses terminées et
     * versements aux propriétaires, chacun avec sa courbe : un point par jour jusqu'à 45 jours, par
     * semaine au-delà. Les versements se lisent toujours par mois entiers. Un paiement dû avant le
     * 1er octobre 2026 compte au jour dû, faute de date d'encaissement fiable.
     *
     * Seuls les montants que l'administrateur a le droit de voir sont rendus ; celui des courses
     * demande `view-bookings` et l'une des permissions d'argent.
     *
     * Sans `from`, la période part du premier jour d'activité (`first_day`). `previous` vaut `null`
     * sans période d'avant, ou si elle commence avant ce premier jour.
     *
     * `422` : jour mal écrit, période à l'envers ou de plus de dix ans, une seule des deux dates
     * d'avant.
     */
    #[QueryParameter('from', 'Premier jour, `Y-m-d`. Sans lui, depuis le début.', type: 'string', example: '2026-12-01')]
    #[QueryParameter('to', 'Dernier jour, `Y-m-d`. Par défaut aujourd\'hui, et jamais après.', type: 'string', example: '2026-12-28')]
    #[QueryParameter('previous_from', 'Premier jour de la période d\'avant, `Y-m-d`.', type: 'string', example: '2026-11-01')]
    #[QueryParameter('previous_to', 'Dernier jour de la période d\'avant, `Y-m-d`.', type: 'string', example: '2026-11-28')]
    public function index(Request $request, BuildFinanceOverview $build, FindFirstActivityDay $findFirstDay): AdminFinanceOverviewData
    {
        return $this->guard($request, 'la lecture des montants du tableau de bord', 'Les montants n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_FINANCE_FAILED',
            function () use ($request, $build, $findFirstDay) {
                $firstDay = $findFirstDay();

                return $build($request->user(), RequestedPeriod::from($request, fn () => $firstDay), RequestedPeriod::previous($request), $firstDay);
            });
    }
}
