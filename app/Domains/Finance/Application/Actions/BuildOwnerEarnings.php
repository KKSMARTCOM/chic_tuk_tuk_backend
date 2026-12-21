<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\MonthlyPayoutData;
use App\Domains\Finance\Application\Data\OwnerEarningsActivityData;
use App\Domains\Finance\Application\Data\OwnerEarningsData;
use App\Domains\Finance\Application\Data\OwnerEarningsMonthData;
use App\Domains\Finance\Application\Data\OwnerEarningsTotalsData;
use App\Domains\Finance\Application\Data\OwnerEarningsVehicleData;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Finance\Domain\Rules\EarningsPeriod;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ce que rapportent tous les tricycles d'un propriétaire sur une période.
 *
 * Seuls comptent les contrats DU propriétaire (en cours ou soldés) : un véhicule qui a changé
 * de mains ne montre pas l'argent de l'ancien propriétaire. La courbe se lit mois par mois, en
 * ouvrant sur le mois d'avant la période ; le net vient du récapitulatif mensuel (chiffres figés
 * des fiches validées, sans second calcul), et son estimation des mois encore sans fiche validée
 * de l'estimation que lit le propriétaire sur l'onglet Paiements. Les cumuls ne portent que sur
 * la période.
 */
final class BuildOwnerEarnings
{
    public function __construct(
        private readonly BuildMonthlyPayoutRecap $recap,
        private readonly BuildDisbursementSummary $summary,
        private readonly BuildStatementFigures $figures,
    ) {}

    public function __invoke(string $ownerId, string $from, string $to): OwnerEarningsData
    {
        $contracts = VehicleContract::query()
            ->where('owner_id', $ownerId)
            ->whereIn('status', ['active', 'completed'])
            ->with('vehicle')
            ->get();

        $vehicles = $contracts->pluck('vehicle')->filter()->unique('id')
            ->sortBy('vehicle_number', SORT_NATURAL)->values();
        $index = $vehicles->pluck('id')->flip();
        $count = $index->count();
        $contractIds = $contracts->pluck('id');
        $firstStart = $contracts->min(fn (VehicleContract $c) => $c->start_date?->toDateString());
        $visible = RemunerationStatement::visibleToOwners();

        $lead = EarningsPeriod::leadMonth($from, $firstStart);
        $months = [...($lead !== null ? [$lead] : []), ...EarningsPeriod::monthsTouched($from, $to)];
        // Le mois d'avant se lit en entier ; les mois de la période, bornés à elle.
        $since = $lead !== null ? $lead.'-01' : $from;

        $collected = $this->fold($months, $this->paymentsByMonth($contractIds, $since, $to), $index);
        $pending = $this->paymentQuery($contractIds, 'pending', $from, $to)
            ->selectRaw('count(*) as n, coalesce(sum(payments.net_amount), 0) as total')->toBase()->first();

        [$previousFrom, $previousTo] = EarningsPeriod::previousRange($from, $to);
        $collectedPrevious = $firstStart !== null && $previousFrom >= $firstStart
            ? (float) $this->paymentQuery($contractIds, 'completed', $previousFrom, $previousTo)->sum('payments.net_amount')
            : null;

        $recaps = $this->fromRecaps($contracts, $months, $lead, $index, $visible);
        $disbursed = $visible ? $this->fold($months, $this->disbursementsByMonth($contractIds, $since, $to), $index) : null;
        $summaries = $visible ? $this->summary->perContract($contractIds) : [];

        $periodMonths = array_values(array_diff($months, [$lead]));
        $inPeriod = fn (array $byMonth) => array_map(
            fn (int $i) => array_sum(array_map(fn (string $m) => $byMonth[$m][$i], $periodMonths)),
            array_keys(array_fill(0, $count, 0)),
        );
        $vehicleCollected = $inPeriod($collected);
        $vehicleDisbursed = $disbursed !== null ? $inPeriod($disbursed) : null;

        $vehicleData = $vehicles->map(function ($vehicle, int $i) use ($contracts, $visible, $vehicleCollected, $recaps, $vehicleDisbursed, $summaries) {
            // Le reste à verser de CE véhicule, à ce jour, jamais négatif : le calcul du versement.
            $outstanding = $contracts->where('vehicle_id', $vehicle->id)
                ->sum(fn (VehicleContract $c) => $summaries[$c->id]->outstanding ?? 0.0);

            return new OwnerEarningsVehicleData(
                id: $vehicle->id,
                vehicleNumber: (string) $vehicle->vehicle_number,
                collected: round($vehicleCollected[$i], 2),
                netValidated: $visible ? round($recaps['validated'][$i], 2) : null,
                netEstimate: $visible ? round($recaps['estimate'][$i], 2) : null,
                disbursed: $vehicleDisbursed !== null ? round($vehicleDisbursed[$i], 2) : null,
                outstanding: $visible ? round(max(0.0, $outstanding), 2) : null,
            );
        })->all();

        $sum = fn (string $field) => round(array_sum(array_map(fn (OwnerEarningsVehicleData $v) => (float) $v->{$field}, $vehicleData)), 2);

        return new OwnerEarningsData(
            from: $from,
            to: $to,
            statementsVisible: $visible,
            firstStart: $firstStart,
            vehicles: $vehicleData,
            months: array_map(fn (string $month) => new OwnerEarningsMonthData(
                month: $month,
                lead: $month === $lead,
                collected: $this->rounded($collected[$month]),
                net: $visible ? array_map(fn ($v) => $v === null ? null : round($v, 2), $recaps['net'][$month]) : null,
                netEstimate: $visible && $recaps['netEstimate'][$month],
                disbursed: $disbursed !== null ? $this->rounded($disbursed[$month]) : null,
            ), $months),
            totals: new OwnerEarningsTotalsData(
                collected: $sum('collected'),
                collectedPrevious: $collectedPrevious !== null ? round($collectedPrevious, 2) : null,
                pendingCount: (int) $pending->n,
                pendingAmount: round((float) $pending->total, 2),
                chargesDeducted: $visible ? round($recaps['charges'], 2) : null,
                netValidated: $visible ? $sum('netValidated') : null,
                netEstimate: $visible ? $sum('netEstimate') : null,
                disbursed: $visible ? $sum('disbursed') : null,
                // La somme de celui des véhicules : un véhicule trop versé ne retranche rien au dû des autres.
                outstanding: $visible ? $sum('outstanding') : null,
            ),
            activity: $recaps['activity'],
        );
    }

    /** Les paiements de contrat que voit le propriétaire, d'un statut, datés dans la période. */
    private function paymentQuery(Collection $contractIds, string $status, string $from, string $to): Builder
    {
        return Payment::query()->forOwner()
            ->whereIn('payments.vehicle_contract_id', $contractIds)
            ->where('payments.payment_type', 'contract')
            ->where('payments.status', $status)
            ->whereDate('payments.payment_date', '>=', $from)
            ->whereDate('payments.payment_date', '<=', $to);
    }

    /** Les paiements validés, par véhicule et par mois `Y-m`. */
    private function paymentsByMonth(Collection $contractIds, string $from, string $to): Collection
    {
        return $this->paymentQuery($contractIds, 'completed', $from, $to)
            ->join('vehicle_contracts as vc', 'vc.id', '=', 'payments.vehicle_contract_id')
            ->groupByRaw("vc.vehicle_id, to_char(payments.payment_date, 'YYYY-MM')")
            ->selectRaw("vc.vehicle_id as vehicle_id, to_char(payments.payment_date, 'YYYY-MM') as month, sum(payments.net_amount) as total")
            ->toBase()->get();
    }

    /** Les versements enregistrés, à leur date, par véhicule et par mois `Y-m`. */
    private function disbursementsByMonth(Collection $contractIds, string $from, string $to): Collection
    {
        return OwnerDisbursement::query()
            ->join('vehicle_contracts', 'vehicle_contracts.id', '=', 'owner_disbursements.vehicle_contract_id')
            ->whereIn('owner_disbursements.vehicle_contract_id', $contractIds)
            ->where('owner_disbursements.status', 'recorded')
            ->whereBetween('owner_disbursements.paid_on', [$from, $to])
            ->groupByRaw("vehicle_contracts.vehicle_id, to_char(owner_disbursements.paid_on, 'YYYY-MM')")
            ->selectRaw("vehicle_contracts.vehicle_id as vehicle_id, to_char(owner_disbursements.paid_on, 'YYYY-MM') as month, sum(owner_disbursements.amount) as total")
            ->toBase()->get();
    }

    /**
     * Range des sommes par mois et par véhicule : un tableau de montants par mois.
     *
     * @param  list<string>  $months
     * @return array<string, list<float>>
     */
    private function fold(array $months, Collection $rows, Collection $index): array
    {
        $amounts = array_fill_keys($months, array_fill(0, $index->count(), 0.0));
        foreach ($rows as $row) {
            $vehicle = $index->get($row->vehicle_id);
            if ($vehicle !== null && isset($amounts[$row->month])) {
                $amounts[$row->month][$vehicle] += (float) $row->total;
            }
        }

        return $amounts;
    }

    /**
     * @param  list<float>  $values
     * @return list<float>
     */
    private function rounded(array $values): array
    {
        return array_map(fn ($v) => round($v, 2), $values);
    }

    /**
     * Lus dans le récapitulatif de chaque contrat : le net de chaque mois par véhicule (solde dû
     * d'une fiche validée, estimation du mois en cours ou d'un mois clos en relecture, calculée de
     * la même façon, `null` sans chiffre), et sur les seuls mois de la période les charges des
     * fiches validées, les jours d'activité, le net validé et le net estimé de chaque véhicule.
     *
     * @param  list<string>  $months
     * @return array{charges: float, activity: OwnerEarningsActivityData, validated: list<float>, estimate: list<float>, net: array<string, list<float|null>>, netEstimate: array<string, bool>}
     */
    private function fromRecaps(Collection $contracts, array $months, ?string $lead, Collection $index, bool $visible): array
    {
        $net = array_fill_keys($months, array_fill(0, $index->count(), null));
        $netEstimate = array_fill_keys($months, false);
        $validated = array_fill(0, $index->count(), 0.0);
        $estimate = array_fill(0, $index->count(), 0.0);
        $charges = 0.0;
        $counted = $leave = $immobilized = 0;

        foreach ($contracts as $contract) {
            $vehicle = $index->get($contract->vehicle_id);
            /** @var MonthlyPayoutData $payout */
            foreach (($this->recap)($contract) as $payout) {
                $month = $payout->month;
                if (! array_key_exists($month, $net) || $vehicle === null) {
                    continue;
                }
                $value = match (true) {
                    $payout->status === 'validated' => (float) $payout->balanceDue,
                    $visible && $payout->status === 'current' => (float) $payout->balanceDue,
                    $visible && $payout->status === 'review_pending' => ($this->figures)($contract, $month, ownerEstimate: true)->balanceDue,
                    default => null,
                };
                if ($value !== null) {
                    $net[$month][$vehicle] = ($net[$month][$vehicle] ?? 0.0) + $value;
                    $netEstimate[$month] = $netEstimate[$month] || $payout->status !== 'validated';
                }
                if ($month === $lead) {
                    continue;
                }

                $counted += $payout->countedDays;
                $leave += $payout->agentLeaveDays;
                $immobilized += $payout->immobilizationDays;
                if ($payout->status === 'validated') {
                    $validated[$vehicle] += (float) $payout->balanceDue;
                    $charges += (float) $payout->chargesDeducted;
                } elseif ($value !== null) {
                    $estimate[$vehicle] += $value;
                }
            }
        }

        return [
            'charges' => $charges,
            'activity' => new OwnerEarningsActivityData($counted, $leave, $immobilized),
            'validated' => $validated,
            'estimate' => $estimate,
            'net' => $net,
            'netEstimate' => $netEstimate,
        ];
    }
}
