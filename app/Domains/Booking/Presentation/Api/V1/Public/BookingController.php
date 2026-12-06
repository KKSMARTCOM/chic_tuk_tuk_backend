<?php

namespace App\Domains\Booking\Presentation\Api\V1\Public;

use App\Domains\Booking\Application\Actions\CreatePublicBooking;
use App\Domains\Booking\Application\Data\CreatePublicBookingData;
use App\Domains\Booking\Application\Data\PublicBookingCreatedData;
use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Shared\Http\ApiDocs\Created;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

#[Group('Booking — Public')]
final class BookingController
{
    /**
     * Réserver une course en ligne.
     *
     * Endpoint anonyme : throttling posé sur la route, aucun prix accepté en entrée.
     *
     * ⚠️ Son `try/catch` reste écrit à la main, et c'est voulu : toute panne de l'action
     * devient le même 422 sans détail, jamais un 500.
     *
     * Anonyme, limitée à 10 par heure et par IP, et protégée par Cloudflare Turnstile :
     * envoyer `cf_turnstile_token` (un refus ressort en 422 sur ce champ). Aucun prix en
     * entrée : le tarif est recalculé. Un abonnement rend son `enrollment_url`.
     *
     * `422` sans détail si la réservation ne peut pas être enregistrée (itinéraire
     * introuvable…).
     */
    #[Created]
    public function store(CreatePublicBookingData $data, CreatePublicBooking $action, BookingJournal $journal): PublicBookingCreatedData
    {
        try {
            $booking = $action->execute($data);
        } catch (\Throwable $e) {
            Log::error('Échec de création d\'une réservation publique : '.$e->getMessage(), [
                'exception' => $e,
                'phone' => $data->phone,
            ]);

            // `CreateBooking` lève une exception générique quand l'itinéraire ne peut
            // pas être calculé : le détail ne doit pas remonter au client.
            throw new UnprocessableEntityHttpException(
                'La réservation n\'a pas pu être enregistrée. Vérifiez votre trajet et réessayez.',
            );
        }

        $journal->bookingCreatedOnline($booking);

        return PublicBookingCreatedData::fromBooking($booking, 'Votre demande de réservation a bien été enregistrée.')->created();
    }
}
