<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\EarningsBucketData;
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
 * de mains ne montre pas l'argent de l'ancien propriétaire. L'encaissé et le versé se lisent
 * jour par jour ; le net vient du récapitulatif mensuel, donc des chiffres figés des fiches
 * validées et de l'estimation du mois en cours, sans second calcul.
 */
final class BuildOwnerEarnings
{
    public function __construct(
        private readonly BuildMonthlyPayoutRecap $recap,
        private readonly BuildDisbursementSummary $summary,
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
        $contractIds = $contracts->pluck('id');
        $firstStart = $contracts->min(fn (VehicleContract $c) => $c->start_date?->toDateString());
        $buckets = EarningsPeriod::buckets($from, $to);
        $visible = RemunerationStatement::visibleToOwners();

        $collectedDays = $this->paymentsByDay($contractIds, 'completed', $from, $to);
        $collected = $this->fold($buckets, $collectedDays, $index);
        $pending = $this->paymentQuery($contractIds, 'pending', $from, $to)
            ->selectRaw('count(*) as n, coalesce(sum(payments.net_amount), 0) as total')->toBase()->first();

        [$previousFrom, $previousTo] = EarningsPeriod::previousRange($from, $to);
        $collectedPrevious = $firstStart !== null && $previousFrom >= $firstStart
            ? (float) $this->paymentQuery($contractIds, 'completed', $previousFrom, $previousTo)->sum('payments.net_amount')
            : null;

        $months = EarningsPeriod::monthsTouched($from, $to);
        [$net, $charges, $netValidated, $activity, $vehicleNet] = $this->fromRecaps($contracts, $months, $index);

        $disbursed = null;
        if ($visible) {
            $disbursedDays = OwnerDisbursement::query()
                ->join('vehicle_contracts', 'vehicle_contracts.id', '=', 'owner_disbursements.vehicle_contract_id')
                ->whereIn('owner_disbursements.vehicle_contract_id', $contractIds)
                ->where('owner_disbursements.status', 'recorded')
                ->whereBetween('owner_disbursements.paid_on', [$from, $to])
                ->groupBy('vehicle_contracts.vehicle_id', 'owner_disbursements.paid_on')
                ->selectRaw('vehicle_contracts.vehicle_id as vehicle_id, owner_disbursements.paid_on::date::text as day, sum(owner_disbursements.amount) as total')
                ->toBase()->get();
            $disbursed = $this->fold($buckets, $disbursedDays, $index);
        }

        $vehicleCollected = $this->perVehicle($collected, $index->count());
        $vehicleDisbursed = $disbursed !== null ? $this->perVehicle($disbursed, $index->count()) : null;
        $vehicleData = $vehicles->map(function ($vehicle, int $i) use ($contracts, $visible, $vehicleCollected, $vehicleDisbursed, $vehicleNet) {
            $owned = $contracts->where('vehicle_id', $vehicle->id)->pluck('id');

            return new OwnerEarningsVehicleData(
                id: $vehicle->id,
                vehicleNumber: (string) $vehicle->vehicle_number,
                collected: round($vehicleCollected[$i], 2),
                netValidated: $visible ? round($vehicleNet[$i], 2) : null,
                disbursed: $vehicleDisbursed !== null ? round($vehicleDisbursed[$i], 2) : null,
                // Le reste à verser de CE véhicule, à ce jour : le même calcul que le total.
                outstanding: $visible ? round(max(0.0, ($this->summary)($owned)->outstanding), 2) : null,
            );
        })->all();
        // Le reste à verser du cadre est la somme de celui des véhicules : un véhicule trop versé
        // compte pour 0, il ne retranche rien au dû des autres.
        $outstanding = $visible ? array_sum(array_map(fn (OwnerEarningsVehicleData $v) => (float) $v->outstanding, $vehicleData)) : null;

        return new OwnerEarningsData(
            from: $from,
            to: $to,
            statementsVisible: $visible,
            firstStart: $firstStart,
            vehicles: $vehicleData,
            collected: $collected,
            disbursed: $disbursed,
            net: $visible ? $net : null,
            totals: new OwnerEarningsTotalsData(
                collected: round($this->sum($collected), 2),
                collectedPrevious: $collectedPrevious !== null ? round($collectedPrevious, 2) : null,
                pendingCount: (int) $pending->n,
                pendingAmount: round((float) $pending->total, 2),
                chargesDeducted: $visible ? round($charges, 2) : null,
                netValidated: $visible ? round($netValidated, 2) : null,
                disbursed: $disbursed !== null ? round($this->sum($disbursed), 2) : null,
                outstanding: $outstanding !== null ? round($outstanding, 2) : null,
            ),
            activity: $activity,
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
     * Range des sommes par jour et par véhicule dans les seaux de la période.
     *
     * @param  list<array{start: string, end: string}>  $buckets
     * @return list<EarningsBucketData>
     */
    private function fold(array $buckets, Collection $rows, Collection $index): array
    {
        $amounts = array_map(fn () => array_fill(0, $index->count(), 0.0), $buckets);
        foreach ($rows as $row) {
            $vehicle = $index->get($row->vehicle_id);
            if ($vehicle === null) {
                continue;
            }
            foreach ($buckets as $i => $bucket) {
                if ($row->day >= $bucket['start'] && $row->day <= $bucket['end']) {
                    $amounts[$i][$vehicle] += (float) $row->total;
                    break;
                }
            }
        }

        return array_map(
            fn (array $bucket, array $values) => new EarningsBucketData($bucket['start'], $bucket['end'], array_map(fn ($v) => round($v, 2), $values)),
            $buckets, $amounts,
        );
    }

    /**
     * Le net par mois, les charges et le net des fiches validées, les jours d'activité, et le
     * net validé de chaque véhicule, lus dans le récapitulatif de chaque contrat sur les mois touchés.
     *
     * @param  list<string>  $months
     * @return array{0: list<OwnerEarningsMonthData>, 1: float, 2: float, 3: OwnerEarningsActivityData, 4: list<float>}
     */
    private function fromRecaps(Collection $contracts, array $months, Collection $index): array
    {
        $net = [];
        foreach ($months as $month) {
            $net[$month] = ['amounts' => array_fill(0, $index->count(), null), 'estimate' => false, 'review' => false];
        }
        $charges = 0.0;
        $validated = 0.0;
        $validatedByVehicle = array_fill(0, $index->count(), 0.0);
        $counted = $leave = $immobilized = 0;

        foreach ($contracts as $contract) {
            $vehicle = $index->get($contract->vehicle_id);
            /** @var MonthlyPayoutData $payout */
            foreach (($this->recap)($contract) as $payout) {
                if (! isset($net[$payout->month]) || $vehicle === null) {
                    continue;
                }
                $counted += $payout->countedDays;
                $leave += $payout->agentLeaveDays;
                $immobilized += $payout->immobilizationDays;

                if (in_array($payout->status, ['validated', 'current'], true) && $payout->balanceDue !== null) {
                    $net[$payout->month]['amounts'][$vehicle] = ($net[$payout->month]['amounts'][$vehicle] ?? 0.0) + $payout->balanceDue;
                }
                if ($payout->status === 'validated') {
                    $validated += (float) $payout->balanceDue;
                    $validatedByVehicle[$vehicle] += (float) $payout->balanceDue;
                    $charges += (float) $payout->chargesDeducted;
                }
                $net[$payout->month]['estimate'] = $net[$payout->month]['estimate'] || $payout->status === 'current';
                $net[$payout->month]['review'] = $net[$payout->month]['review'] || $payout->status === 'review_pending';
            }
        }

        $list = [];
        foreach ($net as $month => $row) {
            $list[] = new OwnerEarningsMonthData(
                month: $month,
                amounts: array_map(fn ($v) => $v === null ? null : round($v, 2), $row['amounts']),
                isEstimate: $row['estimate'],
                inReview: $row['review'],
            );
        }

        return [$list, $charges, $validated, new OwnerEarningsActivityData($counted, $leave, $immobilized), $validatedByVehicle];
    }

    /**
     * Le total de chaque véhicule, par rang, sur tous les seaux.
     *
     * @param  list<EarningsBucketData>  $buckets
     * @return list<float>
     */
    private function perVehicle(array $buckets, int $count): array
    {
        $totals = array_fill(0, $count, 0.0);
        foreach ($buckets as $bucket) {
            foreach ($bucket->amounts as $i => $amount) {
                $totals[$i] += (float) $amount;
            }
        }

        return $totals;
    }

    /** @param  list<EarningsBucketData>  $buckets */
    private function sum(array $buckets): float
    {
        return array_sum(array_map(fn (EarningsBucketData $b) => array_sum($b->amounts), $buckets));
    }
}
