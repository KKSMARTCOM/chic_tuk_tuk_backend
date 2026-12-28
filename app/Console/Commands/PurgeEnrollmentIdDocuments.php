<?php

namespace App\Console\Commands;

use App\Domains\Booking\Application\Journal\BookingJournal;
use App\Domains\Booking\Domain\Rules\BookingEnd;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Efface la pièce d'identité d'une inscription 3 mois après la fin de son abonnement
 * (2026-10-14). La ligne et les réponses restent.
 *
 * La fin : `BookingEnd`.
 */
class PurgeEnrollmentIdDocuments extends Command
{
    public const RETENTION_MONTHS = 3;

    protected $signature = 'app:purge-enrollment-id-documents';

    protected $description = 'Efface les pièces d\'identité des abonnements terminés depuis plus de 3 mois';

    public function handle(BookingJournal $journal): int
    {
        $limit = now()->subMonths(self::RETENTION_MONTHS)->startOfDay();
        $count = 0;

        // Par identifiant et non par page : la boucle vide la colonne qu'elle filtre, et un
        // découpage par décalage sautait des lignes au-delà de 1000 (2026-10-14).
        SubscriptionEnrollment::query()
            ->with('booking')
            ->whereNotNull('id_document_path')
            ->lazyById()
            ->each(function (SubscriptionEnrollment $enrollment) use ($limit, &$count) {
                $end = BookingEnd::of($enrollment->booking);
                if ($end === null || $end->gte($limit)) {
                    return;
                }
                // Un fichier resté sur le disque n'est pas dit effacé : la nuit suivante réessaie.
                if (! Storage::disk('local')->delete($enrollment->id_document_path)) {
                    return;
                }
                $enrollment->update(['id_document_path' => null, 'id_document_purged_at' => now()]);
                $count++;
            });

        if ($count > 0) {
            $journal->enrollmentIdDocumentsPurged($count);
        }
        $this->info("{$count} pièce(s) d'identité effacée(s).");

        return self::SUCCESS;
    }
}
