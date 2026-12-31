<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\BuildDashboardTodo;
use App\Shared\Data\DashboardTodoData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Les réservations et les dossiers à traiter du tableau de bord de l'administration.
 */
#[Group('Booking — Admin')]
final class BookingDashboardController
{
    use GuardsInternalFailures;

    /**
     * Les dossiers à traiter.
     *
     * Les plus urgents d'abord. Un dossier n'y figure que si l'administrateur a les permissions de le
     * voir et de le traiter ; sans aucune, la liste est vide. Les champs qui ne servent pas à un
     * dossier valent `null`.
     *
     * | `type` | `target_id` | Autres champs |
     * | --- | --- | --- |
     * | `booking_unassigned` | réservation | `label` (client), `at`, `from`, `to` ; cinq au plus, départ demain au plus tard |
     * | `bookings_unassigned_more` | — | `count` (les suivantes) |
     * | `vehicle_immobilized` | véhicule | `label` (numéro), `count` (jours ouvrés d'arrêt) |
     * | `payments_pending` | — | `count`, `amount`, `label` (l'agent qui en a le plus) |
     * | `statements_draft` | — | `month` (`2026-11`), `count` |
     * | `quote_awaiting` | réservation | `label` (client), `at`, `from`, `to` |
     * | `contract_to_settle` | contrat propriétaire | `label` (numéro du véhicule) |
     * | `leave_requests` | — | `count`, `label` (les agents) |
     * | `driver_start` | contrat agent | `label` (l'agent), `at` (date prévue) |
     *
     * `urgency` vaut `high` pour un départ passé ou dans moins de quatre heures, `medium` pour un
     * véhicule immobilisé. `at` est l'heure murale du Bénin, sans décalage.
     *
     * @return DashboardTodoData[]
     */
    public function todo(Request $request, BuildDashboardTodo $build): array
    {
        return $this->guard($request, 'la lecture des dossiers à traiter', 'Les dossiers à traiter n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_TODO_FAILED',
            fn () => $build($request->user()));
    }
}
