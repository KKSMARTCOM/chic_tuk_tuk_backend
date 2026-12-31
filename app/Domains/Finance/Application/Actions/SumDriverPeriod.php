<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\CollectionDate;
use App\Shared\Support\Period;
use Illuminate\Support\Collection;

/** Ce que chaque agent a fait et payé sur une période, tous agents confondus. */
final class SumDriverPeriod
{
    /** @return Collection<string, object{rides: int, total: string}> courses terminées et leur prix, par agent */
    public function rides(Period $period): Collection
    {
        return Booking::query()->where('status', 'completed')->whereNotNull('driver_id')
            ->whereRaw(CompletionDate::sql().' BETWEEN ? AND ?', [$period->from, $period->to])
            ->groupBy('driver_id')->selectRaw('driver_id, count(*) as rides, sum(base_price) as total')
            ->toBase()->get()->keyBy('driver_id');
    }

    /** @return Collection<string, string> commissions encaissées, par agent */
    public function paidCommissions(Period $period): Collection
    {
        return Payment::query()->where('payment_type', 'commission')->where('status', 'completed')
            ->whereRaw(CollectionDate::sql().' BETWEEN ? AND ?', [$period->from, $period->to])
            ->groupBy('driver_id')->selectRaw('driver_id, sum(amount) as total')->toBase()->pluck('total', 'driver_id');
    }
}
