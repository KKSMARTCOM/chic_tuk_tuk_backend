<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\AdminRenewableSubscriptionData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Support\BeninDate;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les abonnements à renouveler : ceux à qui il reste peu de jours, et ceux qui viennent de finir
 * sans l'avoir été. Un abonnement résilié, ou dont le premier jour n'est pas passé, n'en est pas.
 */
final class ListRenewableSubscriptions
{
    private const REMAINING_DAYS = 10;

    private const ENDED_DAYS = 14;

    /** @return list<AdminRenewableSubscriptionData> les finis d'abord, puis par jours restants */
    public function __invoke(User $viewer): array
    {
        $mayRenew = $viewer->can('create-bookings') && $viewer->can('edit-bookings');
        // Fini ce jour-là ou avant : trop ancien pour être encore proposé.
        $tooOld = BeninDate::startOfToday()->subDays(self::ENDED_DAYS)->toDateString();

        return $this->candidates($tooOld)
            ->map(function (Booking $booking) use ($mayRenew) {
                $ended = BookingLifecycle::canRenewSubscription($booking);

                return new AdminRenewableSubscriptionData(
                    id: $booking->id,
                    bookingNumber: $booking->booking_number,
                    client: $booking->client_name ?? $booking->user?->name,
                    remainingDays: $ended ? 0 : max(1, (int) $booking->remaining_days),
                    endedOn: $ended ? max($booking->pickup_date->toDateString(), (string) $booking->last_day) : null,
                    canRenew: $ended && $mayRenew,
                );
            })
            ->filter(fn (AdminRenewableSubscriptionData $row) => $row->endedOn === null || $row->endedOn > $tooOld)
            ->sort(fn (AdminRenewableSubscriptionData $a, AdminRenewableSubscriptionData $b) => [$a->remainingDays, $b->endedOn, $a->client] <=> [$b->remainingDays, $a->endedOn, $b->client])
            ->values()->all();
    }

    /**
     * Tout ce qui peut entrer dans la liste, chargé d'avance ; les vieux abonnements finis restent
     * dans la base.
     */
    private function candidates(string $tooOld)
    {
        return Booking::query()
            ->with(['user:id,name', 'renewal'])
            ->withMax('childBookings as last_day', 'pickup_date')
            ->withExists(BookingLifecycle::openDays())
            ->where('is_recurring', true)->whereNull('parent_booking_id')
            ->whereIn('status', ['completed', 'missed'])->whereNull('subscription_terminated_at')
            ->where('remaining_days', '<=', self::REMAINING_DAYS)
            ->whereDoesntHave('renewal')
            ->where(fn (Builder $q) => $q->where('remaining_days', '>', 1)
                ->orWhere('makeup_go_count', '>', 0)->orWhere('makeup_return_count', '>', 0)
                ->orWhere('pickup_date', '>', $tooOld)
                ->orWhereHas('childBookings', fn (Builder $day) => $day->where('pickup_date', '>', $tooOld)->orWhereIn('status', ['pending', 'confirmed'])))
            ->get();
    }
}
