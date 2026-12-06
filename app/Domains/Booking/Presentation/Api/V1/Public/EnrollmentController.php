<?php

namespace App\Domains\Booking\Presentation\Api\V1\Public;

use App\Domains\Booking\Application\Actions\SubmitEnrollment;
use App\Domains\Booking\Application\Data\PublicEnrollmentData;
use App\Domains\Booking\Application\Data\SubmitEnrollmentData;
use App\Domains\Booking\Domain\Rules\EnrollmentAccess;
use App\Shared\Data\MessageData;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** L'inscription d'un abonnement, par son jeton (spec 2026-10-14, §5.1). */
#[Group('Booking — Public')]
final class EnrollmentController
{
    use GuardsInternalFailures;

    /**
     * Le formulaire d'inscription d'un abonnement, par son jeton.
     *
     * Limitée à 300 lectures par minute.
     *
     * `404` : jeton inconnu ou mal formé. `410 ENROLLMENT_ALREADY_SUBMITTED`, `410
     * ENROLLMENT_LINK_EXPIRED`, `410 ENROLLMENT_BOOKING_CLOSED`.
     */
    public function show(Request $request, string $token): PublicEnrollmentData
    {
        return $this->guard($request, 'la lecture d\'une inscription', 'Le formulaire n\'a pas pu être chargé. Réessayez.', 'ENROLLMENT_READ_FAILED', function () use ($token) {
            $enrollment = EnrollmentAccess::find($token);
            EnrollmentAccess::assertOpen($enrollment);

            return PublicEnrollmentData::fromEnrollment($enrollment);
        }, []);
    }

    /**
     * Envoyer l'inscription d'un abonnement.
     *
     * Multipart si une pièce d'identité est jointe (`id_document`, PDF ou image). Limitée à 30
     * envois par minute.
     *
     * `404` : jeton inconnu. `410 ENROLLMENT_ALREADY_SUBMITTED`, `410
     * ENROLLMENT_LINK_EXPIRED`, `410 ENROLLMENT_BOOKING_CLOSED`.
     */
    #[Created]
    public function submit(Request $request, string $token, SubmitEnrollmentData $data, SubmitEnrollment $submit): MessageData
    {
        return $this->guard($request, 'l\'envoi d\'une inscription', 'L\'inscription n\'a pas pu être enregistrée. Réessayez.', 'ENROLLMENT_SUBMIT_FAILED', function () use ($request, $token, $data, $submit) {
            $submit($token, $data, $request->file('id_document'));

            return (new MessageData('Merci, votre inscription est enregistrée.'))->created();
        }, []);
    }
}
