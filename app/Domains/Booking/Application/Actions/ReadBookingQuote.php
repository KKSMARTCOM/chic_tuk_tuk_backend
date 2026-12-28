<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\Storage;

/**
 * Le fichier du devis, tel qu'il a été généré. Effacé, il n'est pas refait en silence : sa date
 * changerait sans que l'admin l'ait demandé.
 */
final class ReadBookingQuote
{
    public function __invoke(Booking $booking): string
    {
        if ($booking->quote_generated_at === null) {
            throw new ApiException(404, 'QUOTE_NOT_GENERATED', 'Aucun devis n\'a été généré pour cette réservation.');
        }

        $bytes = $booking->quote_path ? Storage::disk('local')->get($booking->quote_path) : null;

        return $bytes ?? throw new ApiException(410, 'QUOTE_EXPIRED', 'Le fichier du devis a été effacé du serveur. Générez-le à nouveau.');
    }
}
