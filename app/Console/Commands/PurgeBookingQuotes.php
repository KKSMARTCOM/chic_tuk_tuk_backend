<?php

namespace App\Console\Commands;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingEnd;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Efface le fichier du devis 3 mois après la fin de la réservation (2026-12-28), pour libérer
 * l'espace. La date de génération reste : la fiche propose alors de le générer à nouveau.
 *
 * Un abonnement renouvelé garde le sien.
 */
class PurgeBookingQuotes extends Command
{
    public const RETENTION_MONTHS = 3;

    protected $signature = 'app:purge-booking-quotes';

    protected $description = 'Efface les devis des réservations terminées depuis plus de 3 mois';

    public function handle(BookingJournal $journal): int
    {
        $limit = now()->subMonths(self::RETENTION_MONTHS)->startOfDay();
        $count = 0;

        // Par identifiant et non par page : la boucle vide la colonne qu'elle filtre.
        Booking::query()
            ->whereNotNull('quote_path')
            ->whereDoesntHave('renewal')
            ->lazyById()
            ->each(function (Booking $booking) use ($limit, &$count) {
                $end = BookingEnd::of($booking);
                if ($end === null || $end->gte($limit)) {
                    return;
                }
                // Un fichier resté sur le disque n'est pas dit effacé : la nuit suivante réessaie.
                $disk = Storage::disk('local');
                if (! $disk->delete($booking->quote_path) && $disk->exists($booking->quote_path)) {
                    return;
                }
                // Régénéré entre-temps, le nouveau fichier garde sa place.
                $count += Booking::whereKey($booking->id)->where('quote_path', $booking->quote_path)->update(['quote_path' => null]);
            });

        if ($count > 0) {
            $journal->quotesPurged($count);
        }
        $this->info("{$count} devis effacé(s).");

        return self::SUCCESS;
    }
}
