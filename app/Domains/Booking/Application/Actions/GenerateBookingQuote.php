<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\BookingQuotePdf;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Générer le devis d'une réservation, ou le refaire : un seul fichier par réservation, daté de sa
 * dernière génération. Son nom est neuf à chaque fois : effacer l'ancien ne peut pas emporter le nouveau.
 *
 * La ligne est verrouillée : une modification simultanée ne laisse pas un devis à l'ancien prix.
 */
final class GenerateBookingQuote
{
    public function __construct(private readonly BookingQuotePdf $pdf) {}

    public function __invoke(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            $booking = Booking::lockForUpdate()->findOrFail($booking->id);

            if (! BookingLifecycle::canGenerateQuote($booking)) {
                throw new ApiException(409, 'QUOTE_NOT_AVAILABLE', 'Cette réservation ne peut pas avoir de devis.');
            }

            $now = now();
            $old = $booking->quote_path;
            $path = "quotes/{$booking->id}-".Str::lower(Str::random(8)).'.pdf';
            if (! Storage::disk('local')->put($path, $this->pdf->render($booking, $now))) {
                throw new \RuntimeException("Le devis {$path} n'a pas pu être écrit.");
            }
            $booking->update(['quote_path' => $path, 'quote_generated_at' => $now]);
            if ($old) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }

            return $booking;
        });
    }
}
