<?php

namespace App\Domains\Booking\Presentation\Api\V1\Admin;

use App\Domains\Booking\Application\Actions\GenerateBookingQuote;
use App\Domains\Booking\Application\Actions\ReadBookingQuote;
use App\Domains\Booking\Application\Data\AdminBookingDetailData;
use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Le devis PDF d'une réservation, à envoyer au client (2026-12-28). */
#[Group('Booking — Admin')]
final class BookingQuoteController
{
    use GuardsInternalFailures;

    public function __construct(private readonly BookingJournal $journal) {}

    /**
     * Générer le devis d'une réservation, ou le refaire.
     *
     * Le devis porte les prix enregistrés et la date de sa génération. Modifier la réservation
     * l'efface. Rend la fiche de la réservation.
     *
     * `409 QUOTE_NOT_AVAILABLE` : trajet retour, journée d'abonnement, réservation annulée ou
     * expirée.
     */
    public function store(Request $request, string $bookingId, GenerateBookingQuote $generate): AdminBookingDetailData
    {
        return $this->guard($request, 'la génération d\'un devis', 'Le devis n\'a pas pu être généré. Réessayez.', 'QUOTE_GENERATE_FAILED', function () use ($bookingId, $generate) {
            $booking = $generate(Booking::findOrFail($bookingId))
                ->load(['user', 'driver.user', 'parentBooking', 'childBookings.driver.user', 'enrollment.people']);
            $this->journal->quoteGenerated($booking);

            return AdminBookingDetailData::fromModel($booking);
        });
    }

    /**
     * Le PDF du devis d'une réservation.
     *
     * `404 QUOTE_NOT_GENERATED` : jamais généré, ou effacé par une modification.
     * `410 QUOTE_EXPIRED` : effacé 3 mois après la fin de la réservation ; le générer à nouveau.
     */
    #[FileResponse('application/pdf')]
    public function show(Request $request, string $bookingId, ReadBookingQuote $read): Response
    {
        return $this->guard($request, 'la lecture d\'un devis', 'Le devis n\'a pas pu être téléchargé.', 'QUOTE_READ_FAILED', function () use ($bookingId, $read) {
            $booking = Booking::findOrFail($bookingId);

            return response($read($booking), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="devis-'.$booking->booking_number.'.pdf"',
            ]);
        });
    }
}
