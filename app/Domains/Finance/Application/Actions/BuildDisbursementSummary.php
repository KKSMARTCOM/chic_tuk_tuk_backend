<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\DisbursementSummaryData;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\RemunerationStatement;

/**
 * Le SEUL calcul des trois chiffres du versement (2026-10-22) :
 * le plafond, l'admin et l'espace propriétaire le lisent. Cumul revenu net = somme des
 * `balance_due` des fiches validées ; un mois sans fiche ajoute 0.
 */
final class BuildDisbursementSummary
{
    /** @param  iterable<string>  $contractIds */
    public function __invoke(iterable $contractIds): DisbursementSummaryData
    {
        $ids = collect($contractIds)->values()->all();

        $netEarned = (float) RemunerationStatement::query()
            ->whereIn('vehicle_contract_id', $ids)->where('status', 'validated')->sum('balance_due');
        $disbursed = (float) OwnerDisbursement::query()
            ->whereIn('vehicle_contract_id', $ids)->where('status', 'recorded')->sum('amount');

        return new DisbursementSummaryData(
            netEarned: round($netEarned, 2),
            disbursed: round($disbursed, 2),
            outstanding: round($netEarned - $disbursed, 2),
        );
    }

    /**
     * Le même calcul, contrat par contrat, en deux sommes groupées plutôt qu'un appel par contrat.
     *
     * @param  iterable<string>  $contractIds
     * @return array<string, DisbursementSummaryData> par identifiant de contrat
     */
    public function perContract(iterable $contractIds): array
    {
        $ids = collect($contractIds)->values()->all();
        $earned = RemunerationStatement::query()->whereIn('vehicle_contract_id', $ids)->where('status', 'validated')
            ->groupBy('vehicle_contract_id')->selectRaw('vehicle_contract_id, sum(balance_due) as total')->pluck('total', 'vehicle_contract_id');
        $paid = OwnerDisbursement::query()->whereIn('vehicle_contract_id', $ids)->where('status', 'recorded')
            ->groupBy('vehicle_contract_id')->selectRaw('vehicle_contract_id, sum(amount) as total')->pluck('total', 'vehicle_contract_id');

        $out = [];
        foreach ($ids as $id) {
            $netEarned = round((float) ($earned[$id] ?? 0), 2);
            $disbursed = round((float) ($paid[$id] ?? 0), 2);
            $out[$id] = new DisbursementSummaryData($netEarned, $disbursed, round($netEarned - $disbursed, 2));
        }

        return $out;
    }
}
