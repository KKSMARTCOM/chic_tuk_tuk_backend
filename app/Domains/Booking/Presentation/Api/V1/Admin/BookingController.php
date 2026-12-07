<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\AssignDriverToBooking;
use App\Domains\Booking\Application\Actions\ChangeBookingStatus;
use App\Domains\Booking\Application\Actions\CreateAdminBooking;
use App\Domains\Booking\Application\Actions\DeleteAdminBooking;
use App\Domains\Booking\Application\Actions\ListAdminBookings;
use App\Domains\Booking\Application\Actions\ListAssignableDrivers;
use App\Domains\Booking\Application\Actions\QuotePrice;
use App\Domains\Booking\Application\Actions\RemoveDriverFromBooking;
use App\Domains\Booking\Application\Actions\ReopenCompletedBooking;
use App\Domains\Booking\Application\Actions\TerminateSubscription;
use App\Domains\Booking\Application\Actions\TransferSubscription;
use App\Domains\Booking\Application\Actions\UpdateAdminBooking;
use App\Domains\Booking\Application\Data\AdminBookingDetailData;
use App\Domains\Booking\Application\Data\AdminBookingPageData;
use App\Domains\Booking\Application\Data\AssignableDriverData;
use App\Domains\Booking\Application\Data\AssignDriverData;
use App\Domains\Booking\Application\Data\CalculatePriceData;
use App\Domains\Booking\Application\Data\ChangeBookingStatusData;
use App\Domains\Booking\Application\Data\CreateAdminBookingData;
use App\Domains\Booking\Application\Data\PriceQuoteData;
use App\Domains\Booking\Application\Data\TerminateSubscriptionData;
use App\Domains\Booking\Application\Data\TransferSubscriptionData;
use App\Domains\Booking\Application\Data\UpdateAdminBookingData;
use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\Booking;
use App\Models\Driver;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les réservations, vues de l'administration : la liste, le dossier de l'une d'elles, et
 * les gestes qui la font avancer.
 *
 * Les pannes imprévues passent par la garde partagée (`GuardsInternalFailures`).
 */
#[Group('Booking — Admin')]
final class BookingController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `BookingJournal`. */
    public function __construct(private readonly BookingJournal $journal) {}

    /**
     * Les réservations, filtrées, triées et paginées.
     *
     * La réponse garde son enveloppe : `data` (la page) et les compteurs à plat, calculés sur
     * tout l'ensemble filtré.
     *
     * `400 INVALID_LIST_QUERY` : un filtre, une valeur de filtre ou un tri hors liste.
     */
    #[QueryParameter('filter[status]', 'Un statut : `pending`, `confirmed`, `in_progress`, `completed`, `cancelled`, `expired`, `missed`.', type: 'string')]
    #[QueryParameter('filter[driver_id]', 'L\'agent qui a PRIS la course (une journée d\'abonnement seulement réservée n\'est pas la sienne).', type: 'string')]
    #[QueryParameter('filter[kind]', '`subscription` (parents et journées d\'abonnement) ou `single` (tout le reste, retours compris).', type: 'string')]
    #[QueryParameter('filter[enrollment]', 'Inscription d\'abonnement : `submitted` ou `missing`.', type: 'string')]
    #[QueryParameter('filter[search]', 'Contenu dans le numéro, le téléphone, le départ ou l\'arrivée.', type: 'string')]
    #[QueryParameter('sort', 'Un de `created_at`, `booking_number`, `base_price`, `pickup_at`, `client_name`, `driver_name` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Réservations par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListAdminBookings $list): AdminBookingPageData
    {
        return $this->guard($request, 'la liste des réservations', 'La liste des réservations n\'a pas pu être chargée. Réessayez.', 'ADMIN_BOOKINGS_FAILED',
            fn () => AdminBookingPageData::fromPaginator($list($request->query())));
    }

    /**
     * Le dossier d'une réservation.
     *
     * Avec ses courses liées (parent, journées, retour), l'agent titulaire d'un abonnement et,
     * pour un abonnement, son inscription (`enrollment`).
     *
     * `pickup_at` part en ISO 8601, sans décalage (`2026-10-05T08:00:00`) : c'est l'heure
     * murale du Bénin (UTC+1), pas un instant. Lu en UTC, il glisserait d'une heure.
     * `started_at` et `completed_at`, eux, gardent leur décalage.
     *
     * `404` : réservation introuvable.
     */
    public function show(Request $request, string $bookingId): AdminBookingDetailData
    {
        return $this->guard($request, 'le dossier d\'une réservation', 'Cette réservation n\'a pas pu être chargée. Réessayez.', 'ADMIN_BOOKING_DETAIL_FAILED',
            fn () => AdminBookingDetailData::fromModel(Booking::with([
                'user', 'driver.user', 'touristCircuit', 'promoCode',
                'parentBooking.user', 'childBookings', 'subscriptionDriver.user', 'enrollment.people',
            ])->findOrFail($bookingId)));
    }

    /**
     * Les agents à qui une course peut être confiée.
     *
     * Les agents à qui la course peut être confiée.
     *
     * ⚠️ Route DISTINCTE de la liste des agents, et non un filtre de celle-ci : le Blade
     * réutilise `/admin/drivers` avec un paramètre `available=1` que le contrôleur ne lit
     * pas, si bien que la fenêtre d'affectation propose tout le monde. Une route qui
     * répond exactement à la question posée ne peut pas se désaccorder ainsi.
     *
     *
     * @return list<AssignableDriverData>
     */
    public function assignableDrivers(Request $request, ListAssignableDrivers $list): array
    {
        return $this->guard($request, 'la liste des agents affectables', 'La liste des agents n\'a pas pu être chargée. Réessayez.', 'ASSIGNABLE_DRIVERS_FAILED',
            fn () => $list()->map(fn (Driver $d) => AssignableDriverData::fromModel($d))->all());
    }

    /**
     * Le devis d'un trajet, pour le formulaire de création ou d'édition.
     *
     * Devis pour le formulaire de création ou d'édition.
     *
     * ⚠️ Réutilise `QuotePrice`, l'action du tunnel PUBLIC, plutôt que d'en tenir une
     * seconde copie : c'est la même tarification, base + majoration horaire selon
     * l'heure de départ et de retour. Route à part et non `/public/pricing/quote`,
     * pour ne pas faire concourir l'usage authentifié de l'administration avec le
     * throttling posé sur l'endpoint anonyme.
     */
    public function quote(Request $request, CalculatePriceData $data, QuotePrice $quote): PriceQuoteData
    {
        return $this->guard($request, 'le calcul d\'un devis', 'Le devis n\'a pas pu être calculé. Vérifiez le trajet et réessayez.', 'ADMIN_BOOKING_QUOTE_FAILED',
            fn () => $quote->execute($data));
    }

    // ----- Les écritures -----------------------------------------------------

    /**
     * Créer une réservation depuis l'administration.
     *
     * ⚠️ Seule route de création qui accepte un prix en entrée : `CreateAdminBookingData`
     * le documente. Aucune anticipation de 24 heures n'est exigée, contrairement au
     * tunnel public — un administrateur saisit souvent une course déjà négociée par
     * téléphone.
     *
     * Un abonnement (`days` > 1) naît avec son inscription et son lien.
     */
    #[Created]
    public function store(Request $request, CreateAdminBookingData $data, CreateAdminBooking $create): AdminBookingDetailData
    {
        return $this->guard($request, 'la création d\'une réservation', 'Cette réservation n\'a pas pu être créée. Vérifiez le trajet et réessayez.', 'BOOKING_CREATE_FAILED', function () use ($data, $create) {
            $booking = $create($data);
            $this->journal->bookingCreated($booking);

            return AdminBookingDetailData::fromModel(
                $booking->load(['user', 'driver.user', 'parentBooking', 'childBookings'])
            )->created();
        });
    }

    /**
     * Affecter un agent à une course.
     *
     * L'affectation passe par l'acceptation : la course devient « Confirmée » au nom de
     * l'agent.
     *
     * `404 DRIVER_NOT_FOUND`, `409 DRIVER_NOT_ASSIGNABLE` (agent indisponible ou compte
     * fermé), `409 BOOKING_ALREADY_ASSIGNED`, `409 BOOKING_NOT_ASSIGNABLE` (course ni en
     * attente ni libre), `409 BOOKING_ALREADY_TAKEN`, `404 NOT_FOUND` (course hors de portée
     * de l'agent).
     */
    public function assignDriver(Request $request, string $bookingId, AssignDriverData $data, AssignDriverToBooking $assign): AdminBookingDetailData
    {
        return $this->guard($request, 'l\'affectation d\'un agent', 'Cet agent n\'a pas pu être affecté.', 'BOOKING_ASSIGN_FAILED', function () use ($bookingId, $data, $assign) {
            $booking = $assign(Booking::findOrFail($bookingId), $data->driverId)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->driverAssigned($booking, $booking->driver);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Retirer l'agent d'une course.
     *
     * `409 BOOKING_NO_DRIVER`, `409 BOOKING_DRIVER_NOT_REMOVABLE` (course commencée ou close),
     * `409 SUBSCRIPTION_HAS_CHILDREN` (abonnement dont des journées existent : le transférer).
     */
    public function removeDriver(Request $request, string $bookingId, RemoveDriverFromBooking $remove): AdminBookingDetailData
    {
        return $this->guard($request, 'le retrait d\'un agent', 'Cet agent n\'a pas pu être retiré.', 'BOOKING_REMOVE_DRIVER_FAILED', function () use ($bookingId, $remove) {
            $booking = Booking::with('driver.user')->findOrFail($bookingId);
            $driver = $booking->driver;

            $booking = $remove($booking)->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->driverRemoved($booking, $driver);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Modifier le trajet et le prix d'une réservation EN ATTENTE.
     *
     * ⚠️ N'accepte AUCUN champ de statut : voir `UpdateAdminBookingData`. Le seul chemin
     * de changement de statut reste `changeStatus()`, qui applique la matrice de
     * transitions et notifie.
     *
     * `409 BOOKING_NOT_EDITABLE` : la réservation n'est plus en attente.
     */
    public function update(Request $request, string $bookingId, UpdateAdminBookingData $data, UpdateAdminBooking $update): AdminBookingDetailData
    {
        return $this->guard($request, 'la modification d\'une réservation', 'Cette réservation n\'a pas pu être modifiée. Vérifiez le trajet et réessayez.', 'BOOKING_UPDATE_FAILED', function () use ($bookingId, $data, $update) {
            $booking = $update(Booking::findOrFail($bookingId), $data)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings', 'enrollment.people']);
            $this->journal->bookingUpdated($booking);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Changer le statut d'une réservation.
     *
     * Statuts permis : `pending`, `confirmed`, `in_progress`, `completed`, `cancelled`.
     * Terminer calcule la commission et le gain de l'agent ; annuler un abonnement en attente
     * ou accepté annule ses journées.
     *
     * `422 VALIDATION_FAILED` sur `status` hors de cette liste, `409 BOOKING_STATUS_FINAL`,
     * `409 BOOKING_TRANSITION_REFUSED`, `409 BOOKING_NO_DRIVER`, `409 BOOKING_NOT_CANCELLABLE`,
     * `409 BOOKING_NOT_COMPLETABLE`.
     */
    public function changeStatus(Request $request, string $bookingId, ChangeBookingStatusData $data, ChangeBookingStatus $change): AdminBookingDetailData
    {
        return $this->guard($request, 'le changement de statut d\'une réservation', 'Le statut n\'a pas pu être modifié.', 'BOOKING_STATUS_FAILED', function () use ($bookingId, $data, $change) {
            $booking = Booking::findOrFail($bookingId);
            $from = $booking->status;

            $booking = $change($booking, $data->status, $data->cancellationReason)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->bookingStatusChanged($booking, $from, $booking->status);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Transférer un abonnement à un autre agent — livré en production par le Blade le
     * 2026-09-25, reporté le 2026-09-27. La règle vit dans `TransferSubscription`.
     *
     * Le nouvel agent est prévenu.
     *
     * `409 SUBSCRIPTION_NOT_PARENT`, `409 SUBSCRIPTION_CLOSED`, `409
     * SUBSCRIPTION_WITHOUT_HOLDER`, `409 SUBSCRIPTION_SAME_HOLDER`, `409 DRIVER_UNAVAILABLE`.
     */
    public function transferSubscription(Request $request, string $bookingId, TransferSubscriptionData $data, TransferSubscription $transfer): AdminBookingDetailData
    {
        return $this->guard($request, 'le transfert d\'un abonnement', 'Cet abonnement n\'a pas pu être transféré.', 'SUBSCRIPTION_TRANSFER_FAILED', function () use ($bookingId, $data, $transfer) {
            $booking = Booking::findOrFail($bookingId);

            $booking = $transfer($booking->id, $data->driverId)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->subscriptionTransferred($booking, Driver::with('user')->find($data->driverId));

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Résilier un abonnement dont le premier jour est fait ou non traité, sans réécrire ce
     * jour : voir `TerminateSubscription`.
     *
     * `409 SUBSCRIPTION_NOT_RUNNING` : plus de course à venir. Un abonnement encore en attente
     * ou accepté s'annule par le changement de statut.
     */
    public function terminateSubscription(Request $request, string $bookingId, TerminateSubscriptionData $data, TerminateSubscription $terminate): AdminBookingDetailData
    {
        return $this->guard($request, 'la résiliation d\'un abonnement', 'Cet abonnement n\'a pas pu être résilié.', 'SUBSCRIPTION_TERMINATE_FAILED', function () use ($bookingId, $data, $terminate) {
            $booking = $terminate(Booking::findOrFail($bookingId), $data->cancellationReason)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->subscriptionTerminated($booking, $data->cancellationReason);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Annuler la clôture d'une course.
     *
     * ⚠️ Route à part, et non un statut de plus dans `changeStatus` : rouvrir DÉFAIT la
     * commission, le gain de l'agent et son compteur de trajets. Glissée dans un menu
     * déroulant, l'opération passerait pour un simple changement d'étiquette.
     *
     * `409 BOOKING_NOT_COMPLETED` : seule une course terminée se rouvre.
     */
    public function reopen(Request $request, string $bookingId, ReopenCompletedBooking $reopen): AdminBookingDetailData
    {
        return $this->guard($request, 'la réouverture d\'une réservation', 'Cette réservation n\'a pas pu être rouverte.', 'BOOKING_REOPEN_FAILED', function () use ($bookingId, $reopen) {
            $booking = $reopen(Booking::findOrFail($bookingId))
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->bookingReopened($booking);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Supprimer une réservation annulée ou expirée.
     *
     * `409 BOOKING_NOT_DELETABLE` : une réservation vivante se termine ou s'annule.
     */
    #[NoContent]
    public function destroy(Request $request, string $bookingId, DeleteAdminBooking $delete): Response
    {
        return $this->guard($request, 'la suppression d\'une réservation', 'Cette réservation n\'a pas pu être supprimée.', 'BOOKING_DELETE_FAILED', function () use ($bookingId, $delete) {
            $booking = Booking::findOrFail($bookingId);
            $delete($booking);
            $this->journal->bookingDeleted($booking->id, $booking->booking_number);

            return response()->noContent();
        });
    }
}
