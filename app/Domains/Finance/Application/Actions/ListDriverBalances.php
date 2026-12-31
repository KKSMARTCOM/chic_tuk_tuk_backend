<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\DriverBalance;

/**
 * Ce que doit chaque agent à ce jour, tous agents confondus : le calcul de sa fiche
 * (`BuildDriverSituation`), en deux sommes groupées plutôt qu'un appel par agent.
 *
 * ⚠️ Un trop-payé compte pour zéro : la somme des dus ne doit pas baisser parce qu'un autre agent
 * a payé d'avance.
 */
final class ListDriverBalances
{
    /** @return array<string, DriverBalance> par identifiant d'agent ; un agent qui ne doit rien peut manquer */
    public function __invoke(): array
    {
        $generated = Commission::query()->where('status', 'active')
            ->groupBy('driver_id')->selectRaw('driver_id, sum(amount) as total')->pluck('total', 'driver_id');
        $payments = Payment::query()
            ->selectRaw("driver_id,
                coalesce(sum(amount) FILTER (WHERE payment_type = 'commission' AND status = 'completed'), 0) as paid,
                coalesce(sum(amount) FILTER (WHERE payment_type = 'contract' AND status = 'pending'), 0) as pending,
                count(*) FILTER (WHERE payment_type = 'contract' AND status = 'pending') as pending_count")
            ->groupBy('driver_id')->toBase()->get()->keyBy('driver_id');

        $balances = [];
        foreach ($generated->keys()->merge($payments->keys())->unique() as $driverId) {
            $row = $payments->get($driverId);
            $balances[$driverId] = new DriverBalance(
                commissionsDue: round(max(0.0, (float) ($generated[$driverId] ?? 0) - (float) ($row->paid ?? 0)), 2),
                pendingPayments: round((float) ($row->pending ?? 0), 2),
                pendingCount: (int) ($row->pending_count ?? 0),
            );
        }

        return $balances;
    }
}
