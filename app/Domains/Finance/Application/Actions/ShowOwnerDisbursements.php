<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\DisbursementSummaryData;
use App\Domains\Finance\Application\Data\OwnerDisbursementData;
use App\Domains\Finance\Application\Data\OwnerDisbursementsData;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\Vehicle;

/**
 * Les versements d'un véhicule, côté propriétaire (2026-10-22). La portée passe par le
 * VÉHICULE du propriétaire, puis par SES contrats sur ce véhicule : un véhicule qui a changé de
 * mains ne montre pas l'argent de l'ancien propriétaire. Hors portée : 404.
 */
final class ShowOwnerDisbursements
{
    public function __construct(private readonly BuildDisbursementSummary $summary) {}

    public function __invoke(string $ownerId, string $vehicleId): OwnerDisbursementsData
    {
        $vehicle = Vehicle::query()->where('owner_id', $ownerId)->findOrFail($vehicleId);
        if (! RemunerationStatement::visibleToOwners()) {
            return new OwnerDisbursementsData(summary: null, disbursements: null);
        }

        $contractIds = $vehicle->vehicleContracts()->where('owner_id', $ownerId)->pluck('id');
        $figures = ($this->summary)($contractIds);

        return new OwnerDisbursementsData(
            // Un dû négatif (fiche annulée après des versements) se lit 0 chez le propriétaire.
            summary: new DisbursementSummaryData($figures->netEarned, $figures->disbursed, max(0.0, $figures->outstanding)),
            disbursements: OwnerDisbursement::query()
                ->whereIn('vehicle_contract_id', $contractIds)->where('status', 'recorded')
                ->orderByDesc('paid_on')->orderByDesc('created_at')->get()
                ->map(fn ($d) => OwnerDisbursementData::fromModel($d))->all(),
        );
    }
}
