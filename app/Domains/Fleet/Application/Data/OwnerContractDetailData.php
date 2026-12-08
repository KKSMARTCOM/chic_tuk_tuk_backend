<?php

namespace App\Domains\Fleet\Application\Data;

use App\Domains\Finance\Application\Actions\PresentStatementFigures;
use App\Domains\Finance\Application\Data\StatementFiguresData;
use App\Domains\Finance\Domain\Rules\ContractMonthCalculator;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Data\BaseData;

/**
 * Le contrat véhicule complet, tel que l'onglet Aperçu l'affiche.
 *
 * Les mois effectués et le solde de pauses viennent de `ContractMonthCalculator`, qui
 * compte au calendrier (2026-09-30) : un mois sans jour comptabilisé n'est pas effectué,
 * et allonge d'autant le contrat.
 *
 * ⚠️ La date de fin — prévue comme étendue — n'est plus exposée au propriétaire depuis le
 * 2026-09-30 : il pourrait s'y fier coûte que coûte, alors que la fin réelle dépend des
 * mois non travaillés à venir. Les accesseurs restent sur le modèle pour l'administration.
 */
final class OwnerContractDetailData extends BaseData
{
    public function __construct(
        public int $contractMonths,
        public string $startDate,
        public float $totalAmount,
        public float $totalPaid,
        public float $remainingAmount,
        public float $dailyNetAmount,
        public int $progressPercentage,
        public int $monthsElapsed,
        public float $totalCharges,
        public float $unlimitedInternet,
        public float $spotifyPremium,
        public float $managerRemuneration,
        /** La convention de la simulation financière : 22 jours ouvrés par mois. */
        public int $totalDays,
        public ?float $investedAmount,
        public OwnerContractPauseSummaryData $pauses,
        /**
         * Les chiffres FIGÉS de la dernière fiche de rémunération validée : les cumuls
         * « réalisés » de l'aperçu. `null` sans fiche validée — le front ne recalcule
         * jamais un cumul.
         */
        public ?StatementFiguresData $latestStatement,
    ) {}

    public static function fromModel(VehicleContract $contract): self
    {
        $calculator = ContractMonthCalculator::for($contract);
        $months = (int) $contract->contract_months;
        $worked = $calculator->workedMonths();
        // Porté par le contrat depuis le 2026-10-14 : il n'est plus le même pour tous.
        $invested = $contract->invested_amount;
        $latest = RemunerationStatement::visibleToOwners()
            ? $contract->remunerationStatements()->where('status', 'validated')->orderByDesc('month')->first()
            : null;

        // Sans la réparation retenue par les fiches (2026-11-09).
        $progress = $contract->ownerProgress();

        return new self(
            contractMonths: $months,
            startDate: $contract->start_date->toDateString(),
            totalAmount: (float) $contract->total_amount,
            totalPaid: $progress['paid'],
            remainingAmount: $progress['remaining'],
            dailyNetAmount: $contract->daily_net_amount,
            progressPercentage: $progress['progress'],
            monthsElapsed: $worked,
            totalCharges: $contract->total_charges,
            // `?? 0` : les colonnes ont un défaut à 0 en base, mais les contrats créés
            // avant la migration du 5 août portent des nulls.
            unlimitedInternet: (float) ($contract->unlimited_internet ?? 0),
            spotifyPremium: (float) ($contract->spotify_premium ?? 0),
            managerRemuneration: (float) ($contract->manager_remuneration ?? 0),
            totalDays: $months * 22,
            investedAmount: $invested !== null ? (float) $invested : null,
            pauses: OwnerContractPauseSummaryData::fromContract($contract, $calculator),
            latestStatement: $latest ? StatementFiguresData::fromFigures(app(PresentStatementFigures::class)($latest)) : null,
        );
    }
}
