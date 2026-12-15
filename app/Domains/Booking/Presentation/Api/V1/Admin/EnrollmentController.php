<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Application\Actions\CorrectEnrollment;
use App\Domains\Booking\Application\Actions\RenewEnrollmentLink;
use App\Domains\Booking\Application\Data\AdminBookingDetailData;
use App\Domains\Booking\Application\Data\SubmitEnrollmentData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/** L'inscription d'un abonnement, vue de l'administration (2026-10-14). */
#[Group('Booking — Admin')]
final class EnrollmentController
{
    use GuardsInternalFailures;

    public function __construct(private readonly BookingJournal $journal) {}

    /**
     * Corriger les réponses d'une inscription remplie.
     *
     * `409 ENROLLMENT_NOT_SUBMITTED` : l'inscription n'a pas encore été remplie.
     *
     * Mêmes champs et mêmes règles que l'envoi public, sans les engagements.
     */
    public function update(Request $request, string $bookingId, CorrectEnrollment $correct): AdminBookingDetailData
    {
        return $this->guard($request, 'la correction d\'une inscription', 'L\'inscription n\'a pas pu être corrigée.', 'ENROLLMENT_CORRECT_FAILED', function () use ($request, $bookingId, $correct) {
            $enrollment = $this->enrollmentOf($bookingId);
            // L'état avant les champs : corriger une inscription jamais remplie n'a pas de sens.
            if ($enrollment->submitted_at === null) {
                throw new ApiException(409, 'ENROLLMENT_NOT_SUBMITTED', 'Cette inscription n\'a pas encore été remplie par le client.');
            }
            $validated = Validator::make($request->all(), SubmitEnrollmentData::answerRules(), SubmitEnrollmentData::messages())->validate();
            $fields = $correct($enrollment, SubmitEnrollmentData::from($validated + ['commitments' => []]), $request->user());
            // Une correction qui ne change rien n'a rien à tracer (2026-10-14).
            if ($fields !== []) {
                $this->journal->enrollmentCorrected($enrollment->fresh('booking'), $fields);
            }

            return $this->detail($bookingId);
        });
    }

    /**
     * Renouveler le lien d'inscription pour 30 jours.
     *
     * Le jeton ne change pas.
     *
     * `409 ENROLLMENT_ALREADY_SUBMITTED`, `409 ENROLLMENT_BOOKING_CLOSED` (abonnement résilié
     * ou annulé).
     */
    public function renewLink(Request $request, string $bookingId, RenewEnrollmentLink $renew): AdminBookingDetailData
    {
        return $this->guard($request, 'le renouvellement d\'un lien d\'inscription', 'Le lien n\'a pas pu être renouvelé.', 'ENROLLMENT_LINK_FAILED', function () use ($bookingId, $renew) {
            $enrollment = $renew($this->enrollmentOf($bookingId));
            $this->journal->enrollmentLinkRenewed($enrollment->load('booking'));

            return $this->detail($bookingId);
        });
    }

    /**
     * Télécharger la pièce d'identité d'une inscription.
     *
     * Le fichier lui-même (PDF ou image).
     *
     * `410 ENROLLMENT_ID_DOCUMENT_PURGED` : effacée 3 mois après la fin de l'abonnement. `404`
     * : pas de pièce.
     */
    #[FileResponse]
    public function idDocument(Request $request, string $bookingId): Response
    {
        return $this->guard($request, 'le téléchargement d\'une pièce d\'identité', 'La pièce n\'a pas pu être téléchargée.', 'ENROLLMENT_ID_DOCUMENT_FAILED', function () use ($bookingId) {
            $enrollment = $this->enrollmentOf($bookingId);
            if ($enrollment->id_document_purged_at) {
                throw new ApiException(410, 'ENROLLMENT_ID_DOCUMENT_PURGED', 'La pièce d\'identité a été effacée le '.$enrollment->id_document_purged_at->format('d/m/Y').'.');
            }
            if (! $enrollment->id_document_path || ! Storage::disk('local')->exists($enrollment->id_document_path)) {
                throw (new ModelNotFoundException)->setModel(SubscriptionEnrollment::class);
            }

            return Storage::disk('local')->download($enrollment->id_document_path, 'piece-identite-'.$enrollment->booking->booking_number.'.'.pathinfo($enrollment->id_document_path, PATHINFO_EXTENSION));
        });
    }

    private function enrollmentOf(string $bookingId): SubscriptionEnrollment
    {
        return SubscriptionEnrollment::query()->with('booking')->where('booking_id', $bookingId)->firstOrFail();
    }

    private function detail(string $bookingId): AdminBookingDetailData
    {
        $booking = Booking::with(['user', 'driver.user', 'touristCircuit', 'promoCode', 'parentBooking.user', 'childBookings.driver.user', 'subscriptionDriver.user', 'enrollment.people'])->findOrFail($bookingId);

        return AdminBookingDetailData::fromModel($booking);
    }
}
