<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\BuildDashboardTodo;
use App\Domains\Booking\Application\Actions\BuildTrips;
use App\Domains\Booking\Application\Actions\FindTripPath;
use App\Domains\Booking\Application\Actions\ListDayBookings;
use App\Domains\Booking\Application\Actions\ListRenewableSubscriptions;
use App\Domains\Booking\Application\Data\AdminDayBookingData;
use App\Domains\Booking\Application\Data\AdminRenewableSubscriptionData;
use App\Domains\Booking\Application\Data\AdminTripsData;
use App\Domains\Booking\Application\Data\TripPathData;
use App\Domains\Booking\Domain\Rules\Neighborhoods;
use App\Domains\Finance\Application\Actions\FindFirstActivityDay;
use App\Shared\Data\DashboardTodoData;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Http\RequestedPeriod;
use App\Shared\Support\BeninDate;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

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

    /**
     * Les départs d'un jour.
     *
     * Par heure de départ, sans les courses annulées ni expirées. `can_assign` dit si la course attend
     * un agent et si l'administrateur peut l'affecter (`edit-bookings`) ; une journée d'abonnement
     * revient à son titulaire et ne s'affecte pas. `driver.id` vaut `null` sans `view-drivers`.
     *
     * Le jour est celui du Bénin. 422 pour un autre jour qu'aujourd'hui ou demain.
     *
     * @return AdminDayBookingData[]
     */
    #[QueryParameter('day', '`today` (par défaut) ou `tomorrow`.', type: 'string', example: 'tomorrow')]
    public function bookings(Request $request, ListDayBookings $list): array
    {
        $day = Validator::make($request->query(), ['day' => ['nullable', 'string', 'in:today,tomorrow']], ['day.*' => 'Choisissez aujourd\'hui ou demain.'])->validate()['day'] ?? 'today';

        return $this->guard($request, 'la lecture des départs du jour', 'Les départs n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_BOOKINGS_FAILED',
            fn () => $list($request->user(), $day === 'today' ? BeninDate::today() : BeninDate::tomorrow()));
    }

    /**
     * Les abonnements à renouveler.
     *
     * Ceux à qui il reste dix jours ou moins, et ceux finis depuis moins de 14 jours sans avoir été
     * renouvelés : les finis d'abord, puis par jours restants. Ni les résiliés, ni ceux dont le premier
     * jour n'est pas passé. `can_renew` : l'abonnement est fini, et l'administrateur a `create-bookings`
     * et `edit-bookings`.
     *
     * @return AdminRenewableSubscriptionData[]
     */
    public function subscriptions(Request $request, ListRenewableSubscriptions $list): array
    {
        return $this->guard($request, 'la lecture des abonnements à renouveler', 'Les abonnements à renouveler n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_SUBSCRIPTIONS_FAILED',
            fn () => $list($request->user()));
    }

    /**
     * Les trajets par quartier.
     *
     * Les courses terminées de la période, rattachées au plus proche des quartiers d'une liste fixe de
     * Cotonou, d'Abomey-Calavi et des environs, à 2 km au plus. Une course dont un bout n'a pas de
     * position, ou est loin de tous, compte dans `off_map` : `total` est la somme des trajets et de
     * `off_map`. Un trajet a un sens : l'aller et le retour font deux lignes.
     *
     * `422` : jour mal écrit, période à l'envers ou de plus de dix ans.
     */
    #[QueryParameter('from', 'Premier jour, `Y-m-d`. Sans lui, depuis le début.', type: 'string', example: '2026-12-01')]
    #[QueryParameter('to', 'Dernier jour, `Y-m-d`. Par défaut aujourd\'hui, et jamais après.', type: 'string', example: '2026-12-28')]
    public function trips(Request $request, BuildTrips $build, FindFirstActivityDay $findFirstDay): AdminTripsData
    {
        return $this->guard($request, 'la lecture des trajets', 'Les trajets n\'ont pas pu être chargés. Réessayez.', 'ADMIN_DASHBOARD_TRIPS_FAILED',
            fn () => $build(RequestedPeriod::from($request, fn () => $findFirstDay())));
    }

    /**
     * Le tracé d'un trajet.
     *
     * Le chemin le long des rues entre deux quartiers, point par point, latitude puis longitude.
     * `coordinates` vaut `null` quand le service de cartes ne répond pas, ou pour un trajet dans un
     * même quartier.
     *
     * `422` : quartier hors de la liste.
     */
    #[QueryParameter('from', 'Quartier de départ.', type: 'string', required: true, example: 'Agla')]
    #[QueryParameter('to', 'Quartier d\'arrivée.', type: 'string', required: true, example: 'Ganhi')]
    public function tripPath(Request $request, FindTripPath $find): TripPathData
    {
        $rule = ['required', 'string', Rule::in(Neighborhoods::names())];
        $trip = Validator::make($request->query(), ['from' => $rule, 'to' => $rule], ['from.*' => 'Choisissez un quartier de départ de la liste.', 'to.*' => 'Choisissez un quartier d\'arrivée de la liste.'])->validate();

        return $this->guard($request, 'la lecture du tracé d\'un trajet', 'Le tracé n\'a pas pu être chargé. Réessayez.', 'ADMIN_DASHBOARD_TRIP_PATH_FAILED',
            fn () => new TripPathData($find($trip['from'], $trip['to'])));
    }
}
