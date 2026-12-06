<?php

namespace App\Domains\Booking\Presentation\Api\V1\Driver;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Application\Actions\AcceptBooking;
use App\Domains\Booking\Application\Actions\CancelBooking;
use App\Domains\Booking\Application\Actions\CompleteBooking;
use App\Domains\Booking\Application\Actions\ListAssignedBookings;
use App\Domains\Booking\Application\Actions\ListAvailableBookings;
use App\Domains\Booking\Application\Actions\ListBookingHistory;
use App\Domains\Booking\Application\Actions\RevokeFromSubscription;
use App\Domains\Booking\Application\Actions\StartBooking;
use App\Domains\Booking\Application\Data\AssignedBookingData;
use App\Domains\Booking\Application\Data\AvailableBookingData;
use App\Domains\Booking\Application\Data\BookingHistoryPageData;
use App\Domains\Booking\Application\Data\CancelBookingData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Models\Driver;
use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/**
 * Les courses de l'espace agent.
 *
 * Les pannes imprévues passent par la garde partagée (`GuardsInternalFailures`), sous le
 * code `DRIVER_BOOKINGS_FAILED` ; validations, refus métier et courses introuvables
 * ressortent intacts.
 */
#[Group('Booking — Agent')]
final class BookingController
{
    use GuardsInternalFailures;

    /** Chaque geste de l'agent est tracé APRÈS sa réussite : voir `BookingJournal`. */
    public function __construct(private readonly BookingJournal $journal) {}

    /** @return list<AvailableBookingData> */
    public function available(Request $request, ListAvailableBookings $list): array
    {
        return $this->lire($request, 'available', fn (Driver $driver) => $list($driver->id)
            // L'agent est passé au Data : `can_be_revoked` dépend de QUI regarde.
            ->map(fn (Booking $b) => AvailableBookingData::fromModel($b, $driver->id))->all());
    }

    /** @return list<AssignedBookingData> */
    public function assigned(Request $request, ListAssignedBookings $list): array
    {
        return $this->lire($request, 'assigned', fn (Driver $driver) => $list($driver->id)
            ->map(fn (Booking $b) => AssignedBookingData::fromModel($b))->all());
    }

    public function history(Request $request, ListBookingHistory $list): BookingHistoryPageData
    {
        return $this->lire($request, 'history', fn (Driver $driver) => BookingHistoryPageData::fromPaginator(
            $list($driver->id, $request->query('search')),
        ));
    }

    public function accept(Request $request, string $id, AcceptBooking $accept): AssignedBookingData
    {
        return $this->ecrire($request, 'accept', function (Driver $driver) use ($id, $accept) {
            // AcceptBooking ne renvoie rien — comme take() avant elle. La course est
            // relue APRÈS l'action : la relire avant donnerait l'état d'avant.
            $accept($id, $driver->id);
            $this->journal->bookingAccepted(Booking::findOrFail($id));

            return $this->courseAssignee($id);
        });
    }

    public function start(Request $request, string $id, StartBooking $start): AssignedBookingData
    {
        return $this->ecrire($request, 'start', function (Driver $driver) use ($id, $start) {
            $start($id, $driver->id);
            $this->journal->bookingStarted(Booking::findOrFail($id));

            return $this->courseAssignee($id);
        });
    }

    public function complete(Request $request, string $id, CompleteBooking $complete): AssignedBookingData
    {
        return $this->ecrire($request, 'complete', function (Driver $driver) use ($id, $complete) {
            $complete($id, $driver->id);
            $this->journal->bookingCompleted(Booking::findOrFail($id));

            return $this->courseAssignee($id);
        });
    }

    /**
     * ⚠️ `CancelBookingData` est TYPE-HINTÉE dans la signature, comme le fait déjà
     * Public\BookingController::store : spatie/laravel-data la construit et la valide
     * depuis la requête avant même d'entrer dans la méthode. Une validation ratée lève
     * donc une ValidationException AVANT la garde, et le renderer la traduit en
     * 422 VALIDATION_FAILED — ce qui est le comportement voulu.
     *
     * Le motif est OBLIGATOIRE ici, contrairement au chemin Blade qui lui substitue
     * « Annulée par le Agent » quand le champ est vide.
     */
    public function cancel(Request $request, string $id, CancelBookingData $data, CancelBooking $cancel): AssignedBookingData
    {
        return $this->ecrire($request, 'cancel', function (Driver $driver) use ($data, $id, $cancel) {
            $booking = $cancel($id, $driver->id, $data->cancellationReason);
            $this->journal->bookingCancelled($booking, $data->cancellationReason);

            return AssignedBookingData::fromModel(
                $booking->load(['user', 'parentBooking.user']),
            );
        });
    }

    public function revoke(Request $request, string $id, RevokeFromSubscription $revoke): AssignedBookingData
    {
        return $this->ecrire($request, 'revoke', function (Driver $driver) use ($id, $revoke) {
            $revoke($id, $driver->id);
            $this->journal->subscriptionRevoked(Booking::findOrFail($id));

            return $this->courseAssignee($id);
        });
    }

    // ----- Plomberie commune ---------------------------------------------------

    /**
     * L'agent courant.
     *
     * Un utilisateur de profil `driver` sans ligne `drivers` est une incohérence de
     * données, pas une panne : sans ce garde, `$driver->id` lèverait un Error que le
     * renderer transformerait en 500 illisible.
     */
    private function agent(Request $request): Driver
    {
        $driver = $request->user()?->driver;

        if (! $driver) {
            throw new ApiException(
                409,
                'DRIVER_PROFILE_MISSING',
                'Votre compte agent est incomplet. Contactez un administrateur.',
            );
        }

        return $driver;
    }

    /** Relit une course et la rend sous sa forme « acceptée », relations chargées. */
    private function courseAssignee(string $id): AssignedBookingData
    {
        return AssignedBookingData::fromModel(
            Booking::with(['user', 'parentBooking.user'])->findOrFail($id),
        );
    }

    private function lire(Request $request, string $quoi, callable $travail): mixed
    {
        return $this->repondre($request, $quoi, $travail, 'Vos courses n\'ont pas pu être chargées. Réessayez.');
    }

    private function ecrire(Request $request, string $quoi, callable $travail): mixed
    {
        return $this->repondre($request, $quoi, $travail, 'L\'action n\'a pas pu être effectuée. Réessayez.');
    }

    private function repondre(Request $request, string $quoi, callable $travail, string $messageDeSecours): mixed
    {
        return $this->guard($request, "l'espace agent [{$quoi}]", $messageDeSecours, 'DRIVER_BOOKINGS_FAILED',
            fn () => $travail($this->agent($request)));
    }
}
