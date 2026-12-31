<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Domain\Enums\FinanceSeries;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\CollectionDate;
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
            FinanceSeries::Rides => [
                Booking::query()->where('bookings.status', 'completed')->toBase(), CompletionDate::sql(), 'bookings.base_price',
            ],
            FinanceSeries::Disbursements => [
                OwnerDisbursement::query()->where('status', 'recorded')->toBase(), 'owner_disbursements.paid_on', 'owner_disbursements.amount',
            ],
        };
    }

    private function payments(string $type): Builder
    {
        return Payment::query()->where('payment_type', $type)->where('status', 'completed')->toBase();
    }
}
