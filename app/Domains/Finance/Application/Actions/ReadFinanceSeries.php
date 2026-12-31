<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Domain\Enums\FinanceSeries;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Finance\Domain\Rules\CollectionDate;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;

/**
 * Les montants d'une suite, jour par jour, en une requête. Chaque suite dit ce qu'elle compte et à
 * quelle date : c'est le seul endroit où ces règles s'écrivent pour le tableau de bord.
 */
final class ReadFinanceSeries
{
    /** @return array<string, float> montant par jour `Y-m-d`, dans l'ordre ; les jours vides n'y sont pas */
    public function byDay(FinanceSeries $series, string $from, string $to): array
    {
        [$query, $day, $amount] = $this->source($series);

        return $query->whereRaw("{$day} BETWEEN ? AND ?", [$from, $to])
            ->selectRaw("{$day} as day, sum({$amount}) as total")
            ->groupByRaw('1')->orderByRaw('1')
            ->pluck('total', 'day')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    public function total(FinanceSeries $series, string $from, string $to): float
    {
        return round(array_sum($this->byDay($series, $from, $to)), 2);
    }

    /** @return array{Builder, string, string} la requête, l'expression du jour, la colonne du montant */
    private function source(FinanceSeries $series): array
    {
        return match ($series) {
            FinanceSeries::ContractPayments => [$this->payments('contract'), CollectionDate::sql(), 'payments.amount'],
            FinanceSeries::PaidCommissions => [$this->payments('commission'), CollectionDate::sql(), 'payments.amount'],
            FinanceSeries::PendingContractPayments => [$this->payments('contract', 'pending'), 'payments.payment_date', 'payments.amount'],
            FinanceSeries::GeneratedCommissions => [
                Commission::query()->where('commissions.status', 'active')->join('bookings', 'bookings.id', '=', 'commissions.booking_id')->toBase(),
                CompletionDate::sql(), 'commissions.amount',
            ],
            FinanceSeries::Rides => [$this->rides()->toBase(), CompletionDate::sql(), 'bookings.base_price'],
            FinanceSeries::SimpleRides => [$this->rides()->whereNot(self::ofSubscription(...))->toBase(), CompletionDate::sql(), 'bookings.base_price'],
            FinanceSeries::SubscriptionRides => [$this->rides()->where(self::ofSubscription(...))->toBase(), CompletionDate::sql(), 'bookings.base_price'],
            FinanceSeries::Disbursements => [
                OwnerDisbursement::query()->where('status', 'recorded')->toBase(), 'owner_disbursements.paid_on', 'owner_disbursements.amount',
            ],
            FinanceSeries::NetStatements => [
                RemunerationStatement::query()->where('status', 'validated')->toBase(),
                "(remuneration_statements.month + interval '1 month')::date", 'remuneration_statements.balance_due',
            ],
        };
    }

    private function payments(string $type, string $status = 'completed'): Builder
    {
        return Payment::query()->where('payment_type', $type)->where('status', $status)->toBase();
    }

    /** @return EloquentBuilder<Booking> */
    private function rides(): EloquentBuilder
    {
        return Booking::query()->where('bookings.status', 'completed');
    }

    /** ⚠️ Avoir une course parente ne suffit pas : le retour d'une course simple en a une aussi. */
    private static function ofSubscription(EloquentBuilder $query): void
    {
        $query->where('is_recurring', true)
            ->orWhereHas('parentBooking', fn (EloquentBuilder $parent) => $parent->where('is_recurring', true));
    }
}
