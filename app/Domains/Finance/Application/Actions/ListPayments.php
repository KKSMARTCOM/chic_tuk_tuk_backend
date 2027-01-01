<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\ContractPaymentAnomalies;
use App\Domains\Finance\Application\Data\AdminPaymentData;
use App\Domains\Finance\Application\Data\AdminPaymentDriverOptionData;
use App\Domains\Finance\Application\Data\AdminPaymentPageData;
use App\Domains\Finance\Application\Data\AdminPaymentStatsData;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\ListDayData;
use App\Shared\Data\ListTotalData;
use App\Shared\Data\PaginationData;
use App\Shared\Http\ApiException;
use App\Shared\Http\ListCounts;
use App\Shared\Http\ListQuery;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * La liste des paiements. Les paiements journaliers s'accumulent sans fin : nombres et totaux se
 * calculent en base, et la page seule est lue.
 */
final class ListPayments
{
    /** Les tris qui rangent par date de paiement : les seuls où un total par jour a un sens. */
    private const BY_DAY = ['payment_date', '-payment_date'];

    /**
     * @param  array<string, mixed>  $params  `filter[driver_id|status|payment_type|search|date_from|date_to|owner_id|anomaly]`,
     *                                         `sort` (amount, payment_date, created_at, driver_name),
     *                                         `page`, `per_page`, `compact`
     */
    public function __invoke(User $viewer, array $params = []): AdminPaymentPageData
    {
        if (($params['filter']['owner_id'] ?? '') !== '' && ! $viewer->can('view-owners')) {
            throw new ApiException(403, 'FORBIDDEN', 'Vous n\'avez pas accès aux propriétaires.');
        }

        // Les paiements annulés sont masqués par défaut (2026-10-01) : ils s'accumulent au fil
        // des reconstitutions et noyaient la liste. Le filtre « Annulé » les montre.
        $shown = Payment::query()->with(['driver.user', 'vehicleContract.vehicle', 'driverContract.vehicle'])
            ->when(($params['filter']['status'] ?? '') === '', fn (Builder $q) => self::kept($q));
        $params['sort'] = ($params['sort'] ?? '') ?: '-payment_date';
        $query = $this->query($shown, $params);
        $total = ListCounts::plain($query)->selectRaw('count(*) as total, coalesce(sum(payments.amount), 0) as amount')->toBase()->first();
        $page = ListQuery::paginate(clone $query, $params, (int) $total->total);
        $payments = collect($page->items());
        VehicleContract::loadFinalStatementDates($payments->pluck('vehicleContract'));
        $compact = filter_var($params['compact'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return new AdminPaymentPageData(
            payments: $payments->map(fn (Payment $payment) => AdminPaymentData::fromModel($payment))->all(),
            pagination: PaginationData::fromPaginator($page),
            stats: $compact ? null : AdminPaymentStatsData::fromStats($this->getPaymentStats()),
            drivers: $compact ? [] : Driver::with(['user', 'activeDriverContract.vehicle', 'driverContracts.vehicle'])->get()
                ->sortBy(fn (Driver $driver) => $driver->user?->name)
                ->map(fn (Driver $driver) => AdminPaymentDriverOptionData::fromModel($driver))
                ->values()
                ->all(),
            counts: ListCounts::of($this->query(Payment::query(), Arr::except($params, ['sort', 'filter.status'])), [
                'all' => self::kept(...),
                'pending' => fn (Builder $q) => $q->where('payments.status', 'pending'),
                'completed' => fn (Builder $q) => $q->where('payments.status', 'completed'),
                'cancelled' => fn (Builder $q) => $q->where('payments.status', 'cancelled'),
            ]),
            total: new ListTotalData($page->total(), (float) $total->amount),
            days: in_array($params['sort'], self::BY_DAY, true) ? $this->days($query, $payments) : [],
        );
    }

    /** Ce que montre « Tous » : les paiements annulés n'y sont pas. */
    private static function kept(Builder $query): Builder
    {
        return $query->where('payments.status', '!=', 'cancelled');
    }

    private function query(Builder $base, array $params): QueryBuilder
    {
        return ListQuery::build($base, $params, fn (QueryBuilder $query) => $query
            ->allowedFilters([
                ListQuery::uuid('driver_id'),
                ListQuery::exact('status'),
                ListQuery::exact('payment_type'),
                // Groupé (2026-09-26) : sans parenthèses, le `orWhere` sur la référence
                // échappait à tous les autres filtres — agent, statut, type, dates.
                ListQuery::search(fn (Builder $q, string $search) => $q->where(fn (Builder $inner) => $inner
                    ->whereHas('driver.user', fn (Builder $user) => $user->where('name', 'ilike', "%{$search}%"))
                    ->orWhereHas('vehicleContract.vehicle', fn (Builder $vehicle) => $vehicle->where('vehicle_number', 'ilike', "%{$search}%"))
                    ->orWhereHas('driverContract.vehicle', fn (Builder $vehicle) => $vehicle->where('vehicle_number', 'ilike', "%{$search}%"))
                    ->orWhere('reference_number', 'ilike', "%{$search}%"))),
                ListQuery::date('date_from', 'payment_date', '>='),
                ListQuery::date('date_to', 'payment_date', '<='),
                // Depuis le dossier d'un propriétaire (2026-11-04) : ses paiements de contrat, sans
                // ceux qui reviennent à l'agence — la règle de `total_paid`.
                AllowedFilter::callback('owner_id', fn (Builder $q, $ownerId) => Str::isUuid($ownerId)
                    ? $q->forOwner()->where('payment_type', 'contract')
                        ->whereHas('vehicleContract', fn (Builder $c) => $c->where('owner_id', $ownerId))
                    : throw ListQuery::refused())->ignore(''),
                // Les anomalies de l'audit, retrouvées à l'écran (2026-10-01).
                AllowedFilter::callback('anomaly', fn (Builder $q, $kind) => is_string($kind)
                    ? ContractPaymentAnomalies::apply($q, $kind, $this->stoppedDayIds(...))
                    : throw ListQuery::refused())->ignore(''),
            ])
            ->allowedSorts([
                'amount', 'created_at',
                // Date du paiement, puis date d'enregistrement.
                AllowedSort::callback('payment_date', fn (Builder $q, bool $descending) => $q
                    ->orderBy('payments.payment_date', $descending ? 'desc' : 'asc')
                    ->orderBy('payments.created_at', $descending ? 'desc' : 'asc')),
                AllowedSort::callback('driver_name', fn (Builder $q, bool $descending) => $q->orderBy(
                    User::select('users.name')
                        ->join('drivers', 'drivers.user_id', '=', 'users.id')
                        ->whereColumn('drivers.id', 'payments.driver_id')
                        ->limit(1),
                    $descending ? 'desc' : 'asc',
                )),
            ]));
    }

    /** @return list<string> lus une seule fois pour la liste et ses nombres : tous les contrats y passent */
    private function stoppedDayIds(): array
    {
        return once(fn () => ContractPaymentAnomalies::stoppedDayIds());
    }

    /**
     * Les totaux des jours de la page, sur toute la liste filtrée.
     *
     * @param  Collection<int, Payment>  $payments
     * @return list<ListDayData>
     */
    private function days(QueryBuilder $query, Collection $payments): array
    {
        $dates = $payments->map(fn (Payment $payment) => $payment->payment_date?->toDateString())->filter()->unique()->values();
        if ($dates->isEmpty()) {
            return [];
        }

        $byDate = ListCounts::plain($query)->whereIn('payments.payment_date', $dates)
            ->selectRaw("payment_date::date as day, count(*) as total, sum(payments.amount) as amount, count(*) filter (where payments.status = 'pending') as pending")
            ->groupBy('payment_date')->toBase()->get()->keyBy('day');

        return $dates->map(fn (string $date) => new ListDayData($date, (int) $byDate[$date]->total,
            amount: (float) $byDate[$date]->amount, pending: (int) $byDate[$date]->pending))->all();
    }

    /**
     * Obtenir les statistiques des paiements
     */
    private function getPaymentStats()
    {
        $validatedCommissionAmount = Payment::where('payment_type', 'commission')
            ->where('status', 'completed')
            ->sum('amount');
        $totalCommissionCount = Payment::where('payment_type', 'commission')
            ->where('status', 'completed')
            ->count();
        $totalDue = Commission::where('status', 'active')->sum('amount');
        $totalPaidThisMonth = Payment::where('payment_type', 'commission')
            ->whereMonth('payment_date', Carbon::now()->month)
            ->whereYear('payment_date', Carbon::now()->year)
            ->where('status', 'completed')
            ->sum('amount');

        $validatedPaymentsCount = Payment::where('payment_type', 'contract')
            ->where('status', 'completed')
            ->count();
        $validatedPaymentsAmount = Payment::where('payment_type', 'contract')
            ->where('status', 'completed')
            ->sum('amount');
        $pendingPaymentsCount = Payment::where('payment_type', 'contract')
            ->where('status', 'pending')
            ->count();
        $pendingPaymentsAmount = Payment::where('payment_type', 'contract')
            ->where('status', 'pending')
            ->sum('amount');
        $cancelledPaymentsAmount = Payment::where('payment_type', 'contract')
            ->where('status', 'cancelled')
            ->sum('amount');
        $cancelledPaymentsCount = Payment::where('payment_type', 'contract')
            ->where('status', 'cancelled')
            ->count();

        return [
            // Type = commission
            'total_paid' => $validatedCommissionAmount,
            'total_paid_commission' => $validatedCommissionAmount,
            'total_due' => $totalDue,
            'balance_due' => $totalDue - $validatedCommissionAmount,
            'paid_this_month' => $totalPaidThisMonth,
            'payments_count' => $totalCommissionCount,

            // Type = contrat
            'validated_payments_amount' => $validatedPaymentsAmount,
            'validated_payments_count' => $validatedPaymentsCount,
            'pending_payments_amount' => $pendingPaymentsAmount,
            'pending_payments_count' => $pendingPaymentsCount,
            'cancelled_payments_amount' => $cancelledPaymentsAmount,
            'cancelled_payments_count' => $cancelledPaymentsCount,
        ];
    }
}
