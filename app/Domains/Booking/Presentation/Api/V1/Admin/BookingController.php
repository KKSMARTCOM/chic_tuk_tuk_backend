<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Journal\BookingJournal;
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
use App\Domains\Booking\Application\Data\TerminateSubscriptionData;
use App\Domains\Booking\Application\Data\TransferSubscriptionData;
use App\Domains\Booking\Application\Data\UpdateAdminBookingData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Models\Driver;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Les réservations, vues de l'administration : la liste, le dossier de l'une d'elles, et
 * les quatre gestes qui la font avancer.
 *
 * Mêmes règles de try/catch que les autres contrôleurs de l'API : ValidationException,
 * ApiException et ModelNotFoundException relancées EN PREMIER, `\Throwable` et non
 * `\Exception`, et le message d'exception au journal seulement.
 */
final class BookingController
{
    /** Chaque écriture est tracée APRÈS sa réussite : voir `BookingJournal`. */
    public function __construct(private readonly BookingJournal $journal) {}

    public function index(Request $request, ListAdminBookings $list): JsonResponse
    {
        try {
            $page = $list($request->query());

            return response()->json(AdminBookingPageData::fromPaginator($page));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la liste des réservations',
                'La liste des réservations n\'a pas pu être chargée. Réessayez.', 'ADMIN_BOOKINGS_FAILED');
        }
    }

    public function show(Request $request, string $bookingId): JsonResponse
    {
        try {
            $booking = Booking::with([
                'user', 'driver.user', 'touristCircuit', 'promoCode',
                'parentBooking.user', 'childBookings', 'subscriptionDriver.user', 'enrollment.people',
            ])->findOrFail($bookingId);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'le dossier d\'une réservation',
                'Cette réservation n\'a pas pu être chargée. Réessayez.', 'ADMIN_BOOKING_DETAIL_FAILED');
        }
    }

    /**
     * Les agents à qui la course peut être confiée.
     *
     * ⚠️ Route DISTINCTE de la liste des agents, et non un filtre de celle-ci : le Blade
     * réutilise `/admin/drivers` avec un paramètre `available=1` que le contrôleur ne lit
     * pas, si bien que la fenêtre d'affectation propose tout le monde. Une route qui
     * répond exactement à la question posée ne peut pas se désaccorder ainsi.
     */
    public function assignableDrivers(Request $request, ListAssignableDrivers $list): JsonResponse
    {
        try {
            return response()->json(
                $list()->map(fn (Driver $d) => AssignableDriverData::fromModel($d))->all()
            );
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la liste des agents affectables',
                'La liste des agents n\'a pas pu être chargée. Réessayez.', 'ASSIGNABLE_DRIVERS_FAILED');
        }
    }

    /**
     * Devis pour le formulaire de création ou d'édition.
     *
     * ⚠️ Réutilise `QuotePrice`, l'action du tunnel PUBLIC, plutôt que d'en tenir une
     * seconde copie : c'est la même tarification, base + majoration horaire selon
     * l'heure de départ et de retour. Route à part et non `/public/pricing/quote`,
     * pour ne pas faire concourir l'usage authentifié de l'administration avec le
     * throttling posé sur l'endpoint anonyme.
     */
    public function quote(Request $request, CalculatePriceData $data, QuotePrice $quote): JsonResponse
    {
        try {
            return response()->json($quote->execute($data));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'le calcul d\'un devis',
                'Le devis n\'a pas pu être calculé. Vérifiez le trajet et réessayez.', 'ADMIN_BOOKING_QUOTE_FAILED');
        }
    }

    // ----- Les écritures -----------------------------------------------------

    /**
     * Créer une réservation depuis l'administration.
     *
     * ⚠️ Seule route de création qui accepte un prix en entrée : `CreateAdminBookingData`
     * le documente. Aucune anticipation de 24 heures n'est exigée, contrairement au
     * tunnel public — un administrateur saisit souvent une course déjà négociée par
     * téléphone.
     */
    public function store(Request $request, CreateAdminBookingData $data, CreateAdminBooking $create): JsonResponse
    {
        try {
            $booking = $create($data);
            $this->journal->bookingCreated($booking);

            return response()->json(
                AdminBookingDetailData::fromModel(
                    $booking->load(['user', 'driver.user', 'parentBooking', 'childBookings'])
                ),
                201,
            );
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la création d\'une réservation',
                'Cette réservation n\'a pas pu être créée. Vérifiez le trajet et réessayez.', 'BOOKING_CREATE_FAILED');
        }
    }

    public function assignDriver(Request $request, string $bookingId, AssignDriverData $data, AssignDriverToBooking $assign): JsonResponse
    {
        try {
            $booking = $assign(Booking::findOrFail($bookingId), $data->driverId)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->driverAssigned($booking, $booking->driver);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'l\'affectation d\'un agent',
                'Cet agent n\'a pas pu être affecté.', 'BOOKING_ASSIGN_FAILED');
        }
    }

    public function removeDriver(Request $request, string $bookingId, RemoveDriverFromBooking $remove): JsonResponse
    {
        try {
            $booking = Booking::with('driver.user')->findOrFail($bookingId);
            $driver = $booking->driver;

            $booking = $remove($booking)->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->driverRemoved($booking, $driver);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'le retrait d\'un agent',
                'Cet agent n\'a pas pu être retiré.', 'BOOKING_REMOVE_DRIVER_FAILED');
        }
    }

    /**
     * Modifier le trajet et le prix d'une réservation EN ATTENTE.
     *
     * ⚠️ N'accepte AUCUN champ de statut : voir `UpdateAdminBookingData`. Le seul chemin
     * de changement de statut reste `changeStatus()`, qui applique la matrice de
     * transitions et notifie.
     */
    public function update(Request $request, string $bookingId, UpdateAdminBookingData $data, UpdateAdminBooking $update): JsonResponse
    {
        try {
            $booking = $update(Booking::findOrFail($bookingId), $data)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings', 'enrollment.people']);
            $this->journal->bookingUpdated($booking);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la modification d\'une réservation',
                'Cette réservation n\'a pas pu être modifiée. Vérifiez le trajet et réessayez.', 'BOOKING_UPDATE_FAILED');
        }
    }

    public function changeStatus(Request $request, string $bookingId, ChangeBookingStatusData $data, ChangeBookingStatus $change): JsonResponse
    {
        try {
            $booking = Booking::findOrFail($bookingId);
            $from = $booking->status;

            $booking = $change($booking, $data->status, $data->cancellationReason)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->bookingStatusChanged($booking, $from, $booking->status);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'le changement de statut d\'une réservation',
                'Le statut n\'a pas pu être modifié.', 'BOOKING_STATUS_FAILED');
        }
    }

    /**
     * Transférer un abonnement à un autre agent — livré en production par le Blade le
     * 2026-09-25, reporté le 2026-09-27. La règle vit dans `TransferSubscription`.
     */
    public function transferSubscription(
        Request $request,
        string $bookingId,
        TransferSubscriptionData $data,
        TransferSubscription $transfer,
    ): JsonResponse {
        try {
            $booking = Booking::findOrFail($bookingId);

            $booking = $transfer($booking->id, $data->driverId)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->subscriptionTransferred($booking, Driver::with('user')->find($data->driverId));

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'le transfert d\'un abonnement',
                'Cet abonnement n\'a pas pu être transféré.', 'SUBSCRIPTION_TRANSFER_FAILED');
        }
    }

    /**
     * Résilier un abonnement dont le premier jour est fait ou non traité, sans réécrire ce
     * jour : voir `TerminateSubscription`.
     */
    public function terminateSubscription(
        Request $request,
        string $bookingId,
        TerminateSubscriptionData $data,
        TerminateSubscription $terminate,
    ): JsonResponse {
        try {
            $booking = $terminate(Booking::findOrFail($bookingId), $data->cancellationReason)
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->subscriptionTerminated($booking, $data->cancellationReason);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la résiliation d\'un abonnement',
                'Cet abonnement n\'a pas pu être résilié.', 'SUBSCRIPTION_TERMINATE_FAILED');
        }
    }

    /**
     * Annuler la clôture d'une course.
     *
     * ⚠️ Route à part, et non un statut de plus dans `changeStatus` : rouvrir DÉFAIT la
     * commission, le gain de l'agent et son compteur de trajets. Glissée dans un menu
     * déroulant, l'opération passerait pour un simple changement d'étiquette.
     */
    public function reopen(Request $request, string $bookingId, ReopenCompletedBooking $reopen): JsonResponse
    {
        try {
            $booking = $reopen(Booking::findOrFail($bookingId))
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings']);
            $this->journal->bookingReopened($booking);

            return response()->json(AdminBookingDetailData::fromModel($booking));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la réouverture d\'une réservation',
                'Cette réservation n\'a pas pu être rouverte.', 'BOOKING_REOPEN_FAILED');
        }
    }

    public function destroy(Request $request, string $bookingId, DeleteAdminBooking $delete): Response|JsonResponse
    {
        try {
            $booking = Booking::findOrFail($bookingId);
            $delete($booking);
            $this->journal->bookingDeleted($booking->id, $booking->booking_number);

            return response()->noContent();
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failed($e, $request, 'la suppression d\'une réservation',
                'Cette réservation n\'a pas pu être supprimée.', 'BOOKING_DELETE_FAILED');
        }
    }

    private function failed(\Throwable $e, Request $request, string $what, string $message, string $code): JsonResponse
    {
        Log::error("Erreur lors de {$what} : ".$e->getMessage(), [
            'exception' => $e,
            'user_id' => $request->user()?->id,
        ]);

        return response()->json(['message' => $message, 'code' => $code], 500);
    }
}
