<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Payment;

/**
 * Le revenu d'abonnement d'un agent — ex-`CommissionService::getDriverSubscriptionRevenue()`,
 * déplacé sans changement le 2026-09-27.
 */
final class ComputeDriverSubscriptionRevenue
{
    /**
     * Revenu d'un agent sur les courses d'abonnement (mère ou enfants) qu'il a
     * terminées, réparti par abonnement.
     *
     * Un abonnement paie l'agence directement — pas l'agent au comptant, contrairement
     * à une course simple — donc ce que l'agent a gagné dessus n'est ni une commission
     * ni un dû qu'il reverse : c'est une somme que l'agence lui DOIT, réglée par les
     * paiements de type `subscription_revenue`.
     *
     * Le filtrage passe par `is_subscription_parent`/`is_subscription_child`, les mêmes
     * accessors que le reste du domaine (voir `Booking`) : un simple aller-retour porte
     * lui aussi un `parent_booking_id`, mais son parent n'est pas récurrent, et ces deux
     * accessors sont ce qui l'exclut correctement.
     */
    public function __invoke(string $driverId): array
    {
        $bookings = Booking::where('driver_id', $driverId)
            ->where('status', 'completed')
            ->where(function ($query) {
                $query->where('is_recurring', true)->orWhereNotNull('parent_booking_id');
            })
            ->with(['user', 'parentBooking.user'])
            ->get()
            ->filter(fn ($booking) => $booking->is_subscription_parent || $booking->is_subscription_child);

        $paidBySubscription = Payment::query()
            ->where('driver_id', $driverId)
            ->where('payment_type', 'subscription_revenue')
            ->where('status', 'completed')
            ->whereNotNull('subscription_booking_id')
            ->selectRaw('subscription_booking_id, SUM(amount) as paid')
            ->groupBy('subscription_booking_id')
            ->get()
            ->keyBy('subscription_booking_id');

        $subscriptions = $bookings
            ->groupBy(fn ($booking) => $booking->is_subscription_parent ? $booking->id : $booking->parent_booking_id)
            ->map(function ($group) use ($paidBySubscription) {
                $reference = $group->first()->is_subscription_parent
                    ? $group->first()
                    : $group->first()->parentBooking;
                $amount = (float) $group->sum('driver_earning');
                $paid = (float) ($paidBySubscription->get($reference->id)?->paid ?? 0);

                return [
                    'subscription_id' => $reference->id,
                    'booking_number' => $reference->booking_number,
                    'client_name' => $reference->client_name ?? $reference->user?->name,
                    'bookings_count' => $group->count(),
                    'amount' => $amount,
                    'paid' => $paid,
                    'balance_due' => $amount - $paid,
                    'starts_on' => $reference->pickup_date?->format('Y-m-d'),
                ];
            })
            // Du plus récent au plus ancien, par le premier jour de l'abonnement (2026-12-15).
            ->sortByDesc('starts_on')
            ->values();

        $totalDue = (float) $subscriptions->sum('amount');
        $totalPaid = (float) Payment::where('driver_id', $driverId)
            ->where('payment_type', 'subscription_revenue')
            ->where('status', 'completed')
            ->sum('amount');
        $unallocatedPaid = (float) Payment::query()
            ->where('driver_id', $driverId)
            ->where('payment_type', 'subscription_revenue')
            ->where('status', 'completed')
            ->whereNull('subscription_booking_id')
            ->sum('amount');

        return [
            'subscriptions' => $subscriptions,
            'total_due' => $totalDue,
            'total_paid' => $totalPaid,
            'balance_due' => $totalDue - $totalPaid,
            'unallocated_paid' => $unallocatedPaid,
        ];
    }
}
