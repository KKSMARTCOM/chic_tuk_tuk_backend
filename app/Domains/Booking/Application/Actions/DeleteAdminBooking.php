<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Supprimer une réservation — ex-Admin\BookingController::destroy().
 *
 * ⚠️ Le contrôleur Blade appelait `BookingService::delete()` sans AUCUNE condition, alors
 * que sa propre vue calculait `$canDelete = in_array($booking->status, ['cancelled',
 * 'expired'])` pour décider d'afficher le bouton. La règle n'existait donc que dans le
 * gabarit : un appel direct supprimait n'importe quelle course, y compris une course
 * terminée dont la ligne de commission serait restée orpheline.
 *
 * La suppression n'est là que pour faire le ménage de ce qui n'a pas eu lieu. Une course
 * vivante se termine ou s'annule.
 */
final class DeleteAdminBooking
{
    public function __invoke(Booking $booking): void
    {
        if (! BookingLifecycle::canDelete($booking)) {
            throw new ApiException(
                409,
                'BOOKING_NOT_DELETABLE',
                'Seule une réservation annulée ou expirée peut être supprimée. Annulez-la d\'abord.'
            );
        }

        // La suppression elle-même : ex-`BookingService::delete()`, déplacée ici sans
        // changement le 2026-09-27.
        DB::transaction(fn () => $this->deleteBooking($booking->id));
    }

    private function deleteBooking(string $bookingId)
    {
        // Attend un devis en cours de génération, pour effacer son fichier aussi.
        $booking = Booking::lockForUpdate()->findOrFail($bookingId);

        if (! $booking) {
            throw new \Exception('La course demandée est introuvable.');
        }

        if (! in_array($booking->status, ['cancelled', 'expired'])) {
            throw new \Exception('Cette course ne peut pas être supprimée car elle est en cours ou en attente.');
        }

        // La base efface l'inscription en cascade, pas son fichier : la pièce d'identité
        // resterait sur le disque, hors de portée de la purge (2026-10-14).
        if ($enrollment = $booking->enrollment) {
            if ($enrollment->id_document_path) {
                Storage::disk('local')->delete($enrollment->id_document_path);
            }
            Storage::disk('local')->deleteDirectory("enrollments/{$enrollment->id}");
        }

        // `parent_booking_id` n'a pas de clé étrangère : un retour que personne n'a pris resterait
        // seul dans la liste.
        Booking::where('parent_booking_id', $booking->id)
            ->where('trip_type', 'return')
            ->whereNull('driver_id')
            ->whereIn('status', ['cancelled', 'expired', 'awaiting_client'])
            ->delete();

        $booking->delete();

        if ($booking->quote_path) {
            DB::afterCommit(fn () => Storage::disk('local')->delete($booking->quote_path));
        }
    }
}
