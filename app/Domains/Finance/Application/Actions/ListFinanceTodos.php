<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\DashboardTodoData;

/**
 * L'argent à traiter : les paiements de contrat à valider, et les fiches de rémunération en
 * brouillon.
 */
final class ListFinanceTodos
{
    /** @return list<DashboardTodoData> */
    public function __invoke(User $viewer): array
    {
        return [
            ...($viewer->can('view-payments') && $viewer->can('edit-payments') ? $this->pendingPayments() : []),
            ...($viewer->can('view-remuneration-statements') && $viewer->can('validate-remuneration-statements') ? $this->drafts() : []),
        ];
    }

    /** @return list<DashboardTodoData> une seule ligne, au nom de l'agent qui en a le plus */
    private function pendingPayments(): array
    {
        $byDriver = Payment::query()->where('payment_type', 'contract')->where('status', 'pending')
            ->groupBy('driver_id')->selectRaw('driver_id, count(*) as payments, sum(amount) as total')
            ->orderByRaw('count(*) desc, sum(amount) desc, driver_id')->toBase()->get();
        if ($byDriver->isEmpty()) {
            return [];
        }

        return [new DashboardTodoData('payments_pending',
            label: Driver::with('user:id,name')->find($byDriver->first()->driver_id)?->user?->name,
            count: (int) $byDriver->sum('payments'),
            amount: round((float) $byDriver->sum('total'), 2),
        )];
    }

    /** @return list<DashboardTodoData> une ligne par mois, le plus ancien d'abord */
    private function drafts(): array
    {
        return RemunerationStatement::query()->where('status', 'draft')
            ->groupBy('month')->orderBy('month')->selectRaw('month, count(*) as statements')->toBase()->get()
            ->map(fn (object $row) => new DashboardTodoData('statements_draft', count: (int) $row->statements, month: substr($row->month, 0, 7)))
            ->all();
    }
}
