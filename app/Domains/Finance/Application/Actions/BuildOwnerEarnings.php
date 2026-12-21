<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\EarningsBucketData;
use App\Domains\Finance\Application\Data\MonthlyPayoutData;
use App\Domains\Finance\Application\Data\OwnerEarningsActivityData;
use App\Domains\Finance\Application\Data\OwnerEarningsData;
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
 * de mains ne montre pas l'argent de l'ancien propriétaire. Les paiements validés se lisent jour
 * par jour ; le net vient du récapitulatif mensuel (chiffres figés des fiches validées, sans
 * second calcul), et son estimation des mois encore sans fiche validée de l'estimation que lit le
 * propriétaire sur l'onglet Paiements.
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

        $collected = $this->fold(EarningsPeriod::buckets($from, $to), $this->paymentsByDay($contractIds, 'completed', $from, $to), $index);
        $pending = $this->paymentQuery($contractIds, 'pending', $from, $to)
            ->selectRaw('count(*) as n, coalesce(sum(payments.net_amount), 0) as total')->toBase()->first();

        [$previousFrom, $previousTo] = EarningsPeriod::previousRange($from, $to);
        $collectedPrevious = $firstStart !== null && $previousFrom >= $firstStart
            ? (float) $this->paymentQuery($contractIds, 'completed', $previousFrom, $previousTo)->sum('payments.net_amount')
            : null;

        $recaps = $this->fromRecaps($contracts, EarningsPeriod::monthsTouched($from, $to), $index, $visible);
        $disbursed = $visible ? $this->disbursedByVehicle($contractIds, $from, $to, $index) : null;
        $summaries = $visible ? $this->summary->perContract($contractIds) : [];

        $vehicleCollected = array_fill(0, $count, 0.0);
        foreach ($collected as $bucket) {
            foreach ($bucket->amounts as $i => $amount) {
                $vehicleCollected[$i] += (float) $amount;
            }
        }

        $vehicleData = $vehicles->map(function ($vehicle, int $i) use ($contracts, $visible, $vehicleCollected, $recaps, $disbursed, $summaries) {
            // Le reste à verser de CE véhicule, à ce jour, jamais négatif : le calcul du versement.
            $outstanding = $contracts->where('vehicle_id', $vehicle->id)
                ->sum(fn (VehicleContract $c) => $summaries[$c->id]->outstanding ?? 0.0);

            return new OwnerEarningsVehicleData(
                id: $vehicle->id,
                vehicleNumber: (string) $vehicle->vehicle_number,
                collected: round($vehicleCollected[$i], 2),
                netValidated: $visible ? round($recaps['validated'][$i], 2) : null,
                netEstimate: $visible ? round($recaps['estimate'][$i], 2) : null,
                disbursed: $disbursed !== null ? round($disbursed[$i], 2) : null,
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
            collected: $collected,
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

    private function paymentsByDay(Collection $contractIds, string $status, string $from, string $to): Collection
    {
        return $this->paymentQuery($contractIds, $status, $from, $to)
            ->join('vehicle_contracts as vc', 'vc.id', '=', 'payments.vehicle_contract_id')
            ->groupBy('vc.vehicle_id', 'payments.payment_date')
            ->selectRaw('vc.vehicle_id as vehicle_id, payments.payment_date::date::text as day, sum(payments.net_amount) as total')
            ->toBase()->get();
    }

    /**
     * Le versé de chaque véhicule sur la période, par rang : versements enregistrés, à leur date.
     *
     * @return list<float>
     */
    private function disbursedByVehicle(Collection $contractIds, string $from, string $to, Collection $index): array
    {
        $totals = array_fill(0, $index->count(), 0.0);
        OwnerDisbursement::query()
            ->join('vehicle_contracts', 'vehicle_contracts.id', '=', 'owner_disbursements.vehicle_contract_id')
            ->whereIn('owner_disbursements.vehicle_contract_id', $contractIds)
            ->where('owner_disbursements.status', 'recorded')
            ->whereBetween('owner_disbursements.paid_on', [$from, $to])
            ->groupBy('vehicle_contracts.vehicle_id')
            ->selectRaw('vehicle_contracts.vehicle_id as vehicle_id, sum(owner_disbursements.amount) as total')
            ->toBase()->get()
            ->each(function ($row) use (&$totals, $index) {
                $i = $index->get($row->vehicle_id);
                if ($i !== null) {
                    $totals[$i] += (float) $row->total;
                }
            });

        return $totals;
    }

    /**
     * Range des sommes par jour et par véhicule dans les jours de la période.
     *
     * @param  list<array{start: string, end: string}>  $buckets
     * @return list<EarningsBucketData>
     */
    private function fold(array $buckets, Collection $rows, Collection $index): array
    {
        $position = array_flip(array_column($buckets, 'start'));
        $amounts = array_map(fn () => array_fill(0, $index->count(), 0.0), $buckets);
        foreach ($rows as $row) {
            $vehicle = $index->get($row->vehicle_id);
            $day = $position[$row->day] ?? null;
            if ($vehicle !== null && $day !== null) {
                $amounts[$day][$vehicle] += (float) $row->total;
            }
        }

        return array_map(
            fn (array $bucket, array $values) => new EarningsBucketData($bucket['start'], $bucket['end'], array_map(fn ($v) => round($v, 2), $values)),
            $buckets, $amounts,
        );
    }

    /**
     * Lus dans le récapitulatif de chaque contrat sur les mois touchés : les charges des fiches
     * validées, les jours d'activité, et par véhicule le net validé et le net estimé — l'estimation
     * du mois en cours, et celle d'un mois clos en relecture, calculée de la même façon.
     *
     * @param  list<string>  $months
     * @return array{charges: float, activity: OwnerEarningsActivityData, validated: list<float>, estimate: list<float>}
     */
    private function fromRecaps(Collection $contracts, array $months, Collection $index, bool $visible): array
    {
        $touched = array_flip($months);
        $validated = array_fill(0, $index->count(), 0.0);
        $estimate = array_fill(0, $index->count(), 0.0);
        $charges = 0.0;
        $counted = $leave = $immobilized = 0;

        foreach ($contracts as $contract) {
            $vehicle = $index->get($contract->vehicle_id);
            /** @var MonthlyPayoutData $payout */
            foreach (($this->recap)($contract) as $payout) {
                if (! isset($touched[$payout->month]) || $vehicle === null) {
                    continue;
                }
                $counted += $payout->countedDays;
                $leave += $payout->agentLeaveDays;
                $immobilized += $payout->immobilizationDays;

                if ($payout->status === 'validated') {
                    $validated[$vehicle] += (float) $payout->balanceDue;
                    $charges += (float) $payout->chargesDeducted;
                } elseif ($visible && $payout->status === 'current') {
                    $estimate[$vehicle] += (float) $payout->balanceDue;
                } elseif ($visible && $payout->status === 'review_pending') {
                    $estimate[$vehicle] += ($this->figures)($contract, $payout->month, ownerEstimate: true)->balanceDue;
                }
            }
        }

        return [
            'charges' => $charges,
            'activity' => new OwnerEarningsActivityData($counted, $leave, $immobilized),
            'validated' => $validated,
            'estimate' => $estimate,
        ];
    }
}
