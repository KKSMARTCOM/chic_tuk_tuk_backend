<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\FindFirstActivityDay;
use App\Domains\Workforce\Application\Actions\ListDashboardDrivers;
use App\Domains\Workforce\Application\Data\AdminDashboardDriversData;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Http\RequestedPeriod;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;

/**
 * Les agents sur le tableau de bord de l'administration.
 */
#[Group('Workforce — Admin')]
final class DriverDashboardController
{
    use GuardsInternalFailures;

    /**
     * Les agents du tableau de bord.
     *
     * Les agents dont le compte est actif, par nom. `state` est leur état présent : en course
     * (`on_trip`, même pendant une pause), en pause (`paused`), disponible (`available`), début prévu
     * et pas encore confirmé (`planned`), sans véhicule (`none`).
     *
     * `rides`, `rides_amount` et `commissions_paid` suivent la période ; `commissions_due` et
     * `pending_payments` sont à ce jour. Un chiffre vaut `null` sans sa permission : `view-bookings`
     * pour les courses, avec l'une des permissions d'argent pour leur montant, `view-commissions` pour
     * les commissions, `view-payments` pour les paiements en attente.
     *
     * `422` : jour mal écrit, période à l'envers ou de plus de dix ans.
     */
    #[QueryParameter('from', 'Premier jour, `Y-m-d`. Sans lui, depuis le début.', type: 'string', example: '2026-12-01')]
    #[QueryParameter('to', 'Dernier jour, `Y-m-d`. Par défaut aujourd\'hui, et jamais après.', type: 'string', example: '2026-12-28')]
    public function __invoke(Request $request, ListDashboardDrivers $list, FindFirstActivityDay $findFirstDay): AdminDashboardDriversData
    {
        return $this->guard($request, 'la lecture des agents du tableau de bord', 'Les agents n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_DRIVERS_FAILED',
            fn () => $list($request->user(), RequestedPeriod::from($request, fn () => $findFirstDay())));
    }
}
