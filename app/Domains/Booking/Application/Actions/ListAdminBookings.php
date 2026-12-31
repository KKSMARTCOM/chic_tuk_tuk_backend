<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Application\Data\AdminBookingDriverOptionData;
use App\Domains\Booking\Application\Data\AdminBookingListItemData;
use App\Domains\Booking\Application\Data\AdminBookingPageData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Booking\Domain\Rules\BookingListState;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\ListDayData;
use App\Shared\Http\ListCounts;
use App\Shared\Http\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Les réservations, vues de l'administration.
 *
 * Elles s'accumulent sans fin, chaque course de chaque jour : états, nombres et totaux se calculent
 * en base, et la page seule est lue.
 */
final class ListAdminBookings
{
    /** Les tris qui rangent par jour de départ : les seuls où un total par jour a un sens. */
    private const BY_DAY = ['pickup_at', '-pickup_at'];

    /**
     * @param  array<string, mixed>  $params  `filter[state|status|search|kind|driver_id|enrollment|date_from|date_to]`,
     *                                         `sort` (created_at, booking_number, base_price, pickup_at,
     *                                         client_name, driver_name), `page`, `per_page`, `compact`
     */
    public function __invoke(array $params = []): AdminBookingPageData
    {
        $params['sort'] = ($params['sort'] ?? '') ?: self::defaultSort($params);
        // `parentBooking` est chargé pour le libellé des courses filles et des retours : sans lui,
        // chaque ligne déclencherait sa propre requête.
        $query = $this->query(Booking::query()->with(['user', 'driver.user', 'parentBooking.user']), $params);
        $page = ListQuery::paginate(clone $query, $params);
        $bookings = collect($page->items());
        $ranks = $this->ranks($bookings);

        return new AdminBookingPageData(
            data: $bookings->map(function (Booking $booking) use ($ranks) {
                $rank = $ranks->get($booking->id);
                $booking->setAttribute('subscription_index', $rank?->position);

                return AdminBookingListItemData::fromModel($booking, $rank?->day);
            })->all(),
            currentPage: $page->currentPage(),
            lastPage: $page->lastPage(),
            perPage: $page->perPage(),
            total: $page->total(),
            counts: ListCounts::of(
                $this->query(Booking::query(), Arr::except($params, ['sort', 'filter.state'])),
                ['all' => fn (Builder $q) => $q, ...BookingListState::all()],
            ),
            days: in_array($params['sort'], self::BY_DAY, true) ? $this->days($query, $bookings) : [],
            drivers: filter_var($params['compact'] ?? false, FILTER_VALIDATE_BOOLEAN) ? [] : Driver::with('user')->get()
                ->sortBy(fn (Driver $driver) => $driver->user?->name)
                ->map(fn (Driver $driver) => AdminBookingDriverOptionData::fromModel($driver))
                ->values()->all(),
        );
    }

    /** Le départ le plus proche en haut de ce qui reste à faire, le plus récent en haut du reste. */
    private static function defaultSort(array $params): string
    {
        $state = $params['filter']['state'] ?? '';

        return match (true) {
            $state === '' => '-created_at',
            in_array($state, BookingListState::AHEAD, true) => 'pickup_at',
            default => '-pickup_at',
        };
    }

    private function query(Builder $bookings, array $params): QueryBuilder
    {
        return ListQuery::build($bookings, $params, fn (QueryBuilder $query) => $query
            ->allowedFilters([
                ListQuery::state(BookingListState::all()),
                ListQuery::exact('status'),
                // L'agent qui a PRIS la course : une journée d'abonnement qui lui est
                // réservée (`subscription_driver_id`) sans être acceptée n'est pas la sienne.
                ListQuery::uuid('driver_id'),
                ListQuery::date('date_from', 'pickup_date', '>='),
                ListQuery::date('date_to', 'pickup_date', '<='),
                AllowedFilter::callback('kind', fn (Builder $q, $value) => self::filterKind($q, self::single($value))),
                // L'inscription d'un abonnement (2026-10-14) : sur les parents seulement.
                AllowedFilter::callback('enrollment', fn (Builder $q, $value) => match (self::single($value)) {
                    '' => null,
                    'submitted' => $q->whereHas('enrollment', fn (Builder $e) => $e->whereNotNull('submitted_at')),
                    'missing' => $q->whereHas('enrollment', fn (Builder $e) => $e->whereNull('submitted_at')),
                    default => throw ListQuery::refused(),
                }),
                // Le client porte son nom sur la course quand elle est saisie par l'administration, et sur
                // son compte sinon : chercher les deux, pour ne pas en cacher la moitié.
                ListQuery::search(fn (Builder $q, string $search) => $q->where(fn (Builder $inner) => $inner
                    ->whereAny(['booking_number', 'phone', 'client_name', 'from_location', 'to_location'], 'ilike', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $user) => $user->whereAny(['name', 'phone'], 'ilike', "%{$search}%")))),
            ])
            ->allowedSorts([
                'created_at', 'booking_number', 'base_price',
                // Les colonnes du tableau, triées sur toute la liste depuis le 2026-09-28.
                AllowedSort::callback('pickup_at', fn (Builder $q, bool $descending) => $q
                    ->orderBy('pickup_date', $descending ? 'desc' : 'asc')
                    ->orderBy('pickup_time', $descending ? 'desc' : 'asc')),
                // Ce que l'écran affiche : le nom saisi, sinon celui du compte.
                AllowedSort::callback('client_name', fn (Builder $q, bool $descending) => $q->orderByRaw(
                    'COALESCE(bookings.client_name, (SELECT users.name FROM users WHERE users.id = bookings.user_id)) '.($descending ? 'desc' : 'asc'),
                )),
                AllowedSort::callback('driver_name', fn (Builder $q, bool $descending) => $q->orderBy(
                    User::select('users.name')
                        ->join('drivers', 'drivers.user_id', '=', 'users.id')
                        ->whereColumn('drivers.id', 'bookings.driver_id')
                        ->limit(1),
                    $descending ? 'desc' : 'asc',
                )),
            ])
            ->defaultSort('-created_at'));
    }

    /**
     * Les totaux des jours de la page, sur toute la liste filtrée.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return list<ListDayData>
     */
    private function days(QueryBuilder $query, Collection $bookings): array
    {
        $dates = $bookings->map(fn (Booking $booking) => Carbon::parse($booking->pickup_date)->toDateString())->unique()->values();
        if ($dates->isEmpty()) {
            return [];
        }

        $totals = ListCounts::plain($query);
        [$sql, $bindings] = ListCounts::countWhere($totals, fn (Builder $q) => BookingLifecycle::assignable($q));
        $byDate = $totals->whereIn('bookings.pickup_date', $dates)
            ->selectRaw("pickup_date::date as day, count(*) as total, {$sql} as unassigned", $bindings)
            ->groupBy('pickup_date')->toBase()->get()->keyBy('day');

        return $dates->map(fn (string $date) => new ListDayData($date, (int) $byDate[$date]->total, unassigned: (int) $byDate[$date]->unassigned))->all();
    }

    /**
     * Où se place chaque course d'abonnement de la page : `day`, le rang de sa journée, et
     * `position`, son numéro parmi les courses créées, que porte son libellé.
     *
     * Une journée non traitée se rattrape plus tard : elle ne compte que pour elle-même, sans quoi un
     * abonnement de vingt jours en afficherait vingt et un. L'aller et le retour se comptent à part.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<string, object{id: string, day: int, position: int}>
     */
    private function ranks(Collection $bookings): Collection
    {
        $children = $bookings->filter(fn (Booking $booking) => $booking->is_subscription_child)->pluck('id');
        if ($children->isEmpty()) {
            return collect();
        }

        return DB::table('bookings as child')
            ->join('bookings as other', fn ($join) => $join
                ->on('other.parent_booking_id', '=', 'child.parent_booking_id')
                ->orOn('other.id', '=', 'child.parent_booking_id'))
            ->whereIn('child.id', $children)
            ->groupBy('child.id')
            ->selectRaw("child.id,
                count(distinct other.pickup_date) filter (where other.trip_type = child.trip_type and other.pickup_date <= child.pickup_date
                    and (other.status <> 'missed' or other.id = child.id))::int as day,
                count(*) filter (where other.parent_booking_id is not null and other.created_at <= child.created_at)::int as position")
            ->get()->keyBy('id');
    }

    /**
     * Une seule valeur par filtre : le paquet découpe sur la virgule, et `(string)` d'un
     * tableau levait une erreur — un 500 au lieu d'un 400 (2026-10-14).
     */
    private static function single(mixed $value): string
    {
        if (is_array($value)) {
            throw ListQuery::refused();
        }

        return (string) $value;
    }

    /**
     * Abonnement = le parent (`is_recurring`) et ses journées (parent récurrent) ; course
     * unique = tout le reste, retour d'une course simple compris. La règle de
     * `DescribesBookingKind`, la colonne « Type » de l'écran, traduite en SQL.
     */
    private static function filterKind(Builder $query, string $kind): void
    {
        $subscription = fn (Builder $q) => $q
            ->where('is_recurring', true)
            ->orWhereHas('parentBooking', fn (Builder $parent) => $parent->where('is_recurring', true));

        match ($kind) {
            '' => null,
            'subscription' => $query->where($subscription),
            'single' => $query->whereNot($subscription),
            default => throw ListQuery::refused(),
        };
    }
}
