<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\Concerns\MapsBookingSchedule;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Data\DashboardTodoData;
use App\Shared\Support\BeninDate;

/**
 * Les réservations à traiter : celles qui attendent un agent jusqu'à demain, et les devis qui
 * attendent l'accord du client.
 */
final class ListBookingTodos
{
    use MapsBookingSchedule;

    /** Les réservations montrées une par une ; les suivantes tiennent en une ligne. */
    private const SHOWN = 5;

    private const URGENT_HOURS = 4;

    /** @return list<DashboardTodoData> */
    public function __invoke(User $viewer): array
    {
        if (! $viewer->can('view-bookings') || ! $viewer->can('edit-bookings')) {
            return [];
        }

        return [...$this->unassigned(), ...$this->awaitingClient()];
    }

    /** @return list<DashboardTodoData> */
    private function unassigned(): array
    {
        $waiting = BookingLifecycle::assignable(Booking::query())->whereDate('pickup_date', '<=', BeninDate::tomorrow());
        // Une de plus que montré : elle dit si le reste est urgent.
        $next = (clone $waiting)->with('user:id,name')
            ->orderByRaw('(pickup_date::date + pickup_time::time)')->orderBy('id')
            ->limit(self::SHOWN + 1)->get();

        $todos = $next->take(self::SHOWN)->map(fn (Booking $booking) => $this->row('booking_unassigned', $booking, $this->urgency($booking)))->all();
        if ($next->count() > self::SHOWN) {
            $todos[] = new DashboardTodoData('bookings_unassigned_more', $this->urgency($next->last()), count: $waiting->count() - self::SHOWN);
        }

        return $todos;
    }

    /** @return list<DashboardTodoData> */
    private function awaitingClient(): array
    {
        return Booking::query()->with('user:id,name')
            // Le retour attend avec son aller.
            ->where('status', 'awaiting_client')->whereNull('parent_booking_id')
            ->orderByRaw('(pickup_date::date + pickup_time::time)')->orderBy('id')->get()
            ->map(fn (Booking $booking) => $this->row('quote_awaiting', $booking))->all();
    }

    private function row(string $type, Booking $booking, string $urgency = 'normal'): DashboardTodoData
    {
        return new DashboardTodoData($type, $urgency,
            targetId: $booking->id,
            label: $booking->client_name ?? $booking->user?->name,
            at: self::pickupAt($booking),
            from: $booking->from_location,
            to: $booking->to_location,
        );
    }

    /** Départ passé, ou dans moins de quatre heures : l'heure d'une course est celle du Bénin. */
    private function urgency(Booking $booking): string
    {
        $limit = now(BeninDate::TIMEZONE)->addHours(self::URGENT_HOURS)->format('Y-m-d\TH:i:s');

        return self::pickupAt($booking) < $limit ? 'high' : 'normal';
    }
}
