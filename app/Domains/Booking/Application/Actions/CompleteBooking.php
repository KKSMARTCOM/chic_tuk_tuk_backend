<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Finance\Application\Actions\RecordCommission;
use App\Domains\Booking\Application\Notifications\BookingNotifications;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Terminer une course — ex-BookingService::complete(), déplacée sans réécriture.
 *
 * RecordCommission est injecté plutôt que recopié : la création de la ligne comptable
 * n'appartient pas à ce domaine, et la dupliquer ferait exactement la divergence
 * silencieuse que ce déplacement cherche à supprimer.
 */
final class CompleteBooking
{
    public function __construct(
        private readonly RecordCommission $recordCommission,
        private readonly BookingNotifications $notifications,
    ) {}

    public function __invoke(string $bookingId, string $driverId): Booking
    {
        $resultat = DB::transaction(function () use ($bookingId, $driverId) {

            $booking = Booking::lockForUpdate()->findOrFail($bookingId);

            if (
                $booking->driver_id !== $driverId ||
                $booking->status !== 'in_progress'
            ) {
                throw new ApiException(409, 'BOOKING_NOT_COMPLETABLE', 'Finalisation non autorisée.');
            }

            // Calcul à la completion
            $commission = (int) ceil((($booking->base_price * 15) / 100) / 50) * 50;
            $driverEarning = $booking->base_price - $commission;

            $booking->update([
                'status' => 'completed',
                'completed_at' => now(),
                'commission' => $commission,
                'driver_earning' => $driverEarning,
            ]);

            Driver::where('id', $driverId)->lockForUpdate()->increment('total_trips');

            /**
             * ⚠️ Pas de ligne de commission pour une course d'abonnement (option A,
             * 2026-12-04). Elle entre dans le revenu d'abonnement de l'agent pour son
             * `driver_earning`, prix MOINS commission : la commission y est déjà retenue,
             * une ligne en plus la ferait payer deux fois. Aujourd'hui l'agence encaisse
             * tous les abonnements ; si un jour l'agent en encaisse, c'est ici que « qui
             * encaisse » décidera : l'agent devra la commission et ne recevra pas de revenu.
             */
            if (! $booking->is_subscription_parent && ! $booking->is_subscription_child) {
                ($this->recordCommission)([
                    'driver_id' => $driverId,
                    'booking_id' => $bookingId,
                    'amount' => $commission,
                    'status' => 'active',
                    'date' => now(),
                ]);
            }

            return $booking;
        });

        /**
         * ⚠️ APRÈS la transaction, jamais dedans : un push envoyé à l'intérieur
         * partirait pour une opération qu'un `rollback` annulerait ensuite. `BookingNotifications`
         * n'échoue jamais bruyamment — une notification ne doit pas casser l'action.
         */
        $agent = Driver::with('user')->find($driverId)?->user;

        if ($agent) {
            $this->notifications->bookingCompleted($resultat, $agent);
        }

        return $resultat;
    }
}
