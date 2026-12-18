<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\CreateAdminBookingData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Shared\Http\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renouveler un abonnement achevé (2026-12-18) : un nouvel abonnement, créé comme toute
 * réservation, qui désigne celui qu'il reconduit, reçoit son agent titulaire et reprend son
 * inscription remplie.
 *
 * `409 BOOKING_NOT_RENEWABLE` si l'abonnement n'est plus renouvelable — déjà renouvelé, y compris
 * par un clic simultané, que l'index unique sur `renewed_from_id` arrête. Un agent titulaire qui
 * n'est plus affectable (compte désactivé) ne bloque pas : l'abonnement est créé sans agent.
 * Un renouvellement d'un seul jour est refusé (422 sur `days`) : il créerait une course simple.
 */
final class RenewSubscription
{
    public function __construct(
        private readonly CreateBooking $createBooking,
        private readonly AssignDriverToBooking $assignDriver,
        private readonly CopyEnrollment $copyEnrollment,
    ) {}

    public function __invoke(Booking $source, CreateAdminBookingData $data): Booking
    {
        if ($data->days < 2) {
            throw ValidationException::withMessages(['days' => 'Un renouvellement est un abonnement : au moins 2 jours.']);
        }

        return DB::transaction(function () use ($source, $data) {
            $source = Booking::lockForUpdate()->findOrFail($source->id);

            if (! BookingLifecycle::canRenewSubscription($source)) {
                throw $this->notRenewable();
            }

            $renewed = ($this->createBooking)($data->toServicePayload());

            try {
                $renewed->update(['renewed_from_id' => $source->id]);
            } catch (UniqueConstraintViolationException) {
                throw $this->notRenewable();
            }

            if ($source->subscription_driver_id) {
                try {
                    ($this->assignDriver)($renewed, $source->subscription_driver_id);
                } catch (ApiException $e) {
                    if (! in_array($e->status, [404, 409], true)) {
                        throw $e;
                    }
                }
            }

            $previous = $source->enrollment;
            if ($previous?->submitted_at && $renewed->enrollment) {
                ($this->copyEnrollment)($previous, $renewed->enrollment);
            }

            return $renewed->refresh();
        });
    }

    private function notRenewable(): ApiException
    {
        return new ApiException(409, 'BOOKING_NOT_RENEWABLE', 'Cet abonnement ne peut plus être renouvelé.');
    }
}
