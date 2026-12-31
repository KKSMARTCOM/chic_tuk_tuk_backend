<?php

namespace App\Domains\Finance\Domain\Rules;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Les chiffres mensuels d'un contrat véhicule — SEUL endroit où ces règles s'écrivent
 * (2026-09-30).
 *
 * Charge une fois les pauses et les paiements du contrat, puis calcule chaque mois à la
 * demande, en mémoire. Le calendrier fait foi : les jours viennent des pauses, et
 * les paiements lui sont RAPPROCHÉS — un écart devient une anomalie, jamais une
 * correction silencieuse.
 *
 * ⚠️ Deux sources pour les pauses d'agent : les pauses
 * véhicule `agent_leave` ET les pauses d'agent elles-mêmes. Une pause saisie après coup
 * (`AddHistoricalLeave`) n'a jamais de pause véhicule ; ne lire que `vehicle_pauses` en
 * ferait des jours comptabilisés. Le classement par jour empêche de compter deux fois une
 * pause d'agent ET sa pause véhicule automatique.
 */
final class ContractMonthCalculator
{
    /** @var array<string, ContractMonthFigures> */
    private array $months = [];

    private function __construct(
        private readonly VehicleContract $contract,
        private readonly Carbon $today,
        private readonly Collection $pauses,
        private readonly Collection $payments,
    ) {}

    public static function for(VehicleContract $contract, ?Carbon $today = null): self
    {
        $agentPauses = LeaveRequest::query()
            ->whereIn('driver_contract_id', $contract->driverContracts()->pluck('id'))
            ->whereIn('status', ['ongoing', 'completed'])
            ->get()
            ->map(fn (LeaveRequest $leave) => (object) [
                'start_date' => $leave->start_date,
                'end_date' => $leave->end_date,
                'reason_type' => 'agent_leave',
            ]);

        return new self(
            $contract,
            ($today ?? Carbon::today())->copy()->startOfDay(),
            $contract->pauses()->get()->concat($agentPauses),
            $contract->payments()->get(),
        );
    }

    /**
     * Les mois travaillés de plusieurs contrats, en trois requêtes quel que soit leur nombre. Même
     * calcul que `for()`, qui charge tout le détail d'un seul : des paiements, un mois travaillé ne
     * regarde que ceux d'aujourd'hui.
     *
     * @param  Collection<int, VehicleContract>  $contracts  tous commencés
     * @return array<string, int> par identifiant de contrat
     */
    public static function workedMonthsFor(Collection $contracts, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $ids = $contracts->pluck('id');

        $pauses = VehiclePause::query()->whereIn('vehicle_contract_id', $ids)->get(['vehicle_contract_id', 'start_date', 'end_date', 'reason_type'])
            ->groupBy('vehicle_contract_id');
        $leaves = LeaveRequest::query()
            ->join('driver_contracts', 'driver_contracts.id', '=', 'leave_requests.driver_contract_id')
            ->whereIn('driver_contracts.vehicle_contract_id', $ids)
            ->whereIn('leave_requests.status', ['ongoing', 'completed'])
            ->get(['driver_contracts.vehicle_contract_id', 'leave_requests.start_date', 'leave_requests.end_date'])
            ->each(fn (LeaveRequest $leave) => $leave->setAttribute('reason_type', 'agent_leave'))
            ->groupBy('vehicle_contract_id');
        $payments = Payment::query()->whereIn('vehicle_contract_id', $ids)->whereDate('payment_date', $today)->get()
            ->groupBy('vehicle_contract_id');

        return $contracts->mapWithKeys(fn (VehicleContract $contract) => [$contract->id => (new self(
            $contract,
            $today,
            collect($pauses->get($contract->id))->concat($leaves->get($contract->id, [])),
            collect($payments->get($contract->id)),
        ))->workedMonths()])->all();
    }

    /** @return list<string> */
    public function monthKeys(): array
    {
        $bound = $this->bound();
        $keys = [];

        for ($month = $this->contract->start_date->copy()->startOfMonth(); $month->lte($bound); $month->addMonth()) {
            $keys[] = $month->format('Y-m');
        }

        return $keys;
    }

    public function month(string $monthKey): ContractMonthFigures
    {
        return $this->months[$monthKey] ??= $this->compute($monthKey);
    }

    public function workedMonths(): int
    {
        return collect($this->monthKeys())->filter(fn ($key) => isset($this->months[$key]) ? $this->months[$key]->isWorked : $this->hasCountedDay($key))->count();
    }

    /**
     * Un mois est travaillé dès son premier jour comptabilisé : s'arrêter là évite de classer tous les
     * jours de tous les contrats du tableau de bord (260 ms pour 47 contrats).
     */
    private function hasCountedDay(string $monthKey): bool
    {
        [$from, $to] = $this->range($monthKey);
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if (ContractMonthCalendar::classifyDay($day, $this->pauses) === 'counted') {
                return true;
            }
        }

        return false;
    }

    public function pauseDaysTaken(): int
    {
        return collect($this->monthKeys())->sum(fn ($key) => $this->month($key)->pauseDays);
    }

    /** Les mois travaillés jusqu'à ce mois inclus — le « 02 | 30 » de la fiche. */
    public function workedMonthsUntil(string $monthKey): int
    {
        return collect($this->monthKeys())->filter(fn ($key) => $key <= $monthKey && $this->month($key)->isWorked)->count();
    }

    public function pauseDaysTakenUntil(string $monthKey): int
    {
        return collect($this->monthKeys())->filter(fn ($key) => $key <= $monthKey)->sum(fn ($key) => $this->month($key)->pauseDays);
    }

    /** @return list<string> les jours de pause et d'immobilisation du mois, `Y-m-d` (audit, 2026-10-01) */
    public function stoppedDates(string $monthKey): array
    {
        [$from, $to] = $this->range($monthKey);

        return ContractMonthCalendar::classify($from, $to, $this->pauses)->stoppedDates;
    }

    /** Le dernier jour compté : aujourd'hui, ou la fin du contrat si elle est passée. */
    private function bound(): Carbon
    {
        $end = $this->contract->end_date;

        return $end !== null && $end->lt($this->today) ? $end->copy()->startOfDay() : $this->today;
    }

    private function compute(string $monthKey): ContractMonthFigures
    {
        $monthStart = Carbon::parse($monthKey.'-01')->startOfDay();
        [$from, $to] = $this->range($monthKey);

        $days = ContractMonthCalendar::classify($from, $to, $this->pauses);

        $monthPayments = $this->payments->filter(
            fn ($p) => $p->payment_month !== null && $p->payment_month->format('Y-m') === $monthKey,
        );
        $live = $monthPayments->where('status', '!=', 'cancelled');
        $paidDates = $live->map(fn ($p) => $p->payment_date->toDateString())->unique();
        $pendingOnCounted = $monthPayments->where('status', 'pending')
            ->filter(fn ($p) => in_array($p->payment_date->toDateString(), $days->countedDates, true));

        return new ContractMonthFigures(
            month: $monthKey,
            isCurrent: $monthStart->format('Y-m') === $this->today->format('Y-m'),
            isWorked: $days->countedDays > 0,
            businessDays: $days->businessDays,
            pauseDays: $days->pauseDays,
            immobilizationDays: $days->immobilizationDays,
            countedDays: $days->countedDays,
            validatedAmount: (float) $monthPayments->where('status', 'completed')->sum('net_amount'),
            pendingCount: $monthPayments->where('status', 'pending')->count(),
            pendingAmount: (float) $monthPayments->where('status', 'pending')->sum('net_amount'),
            cancelledAmount: (float) $monthPayments->where('status', 'cancelled')->sum('net_amount'),
            paymentsOnStoppedDays: $live->filter(fn ($p) => in_array($p->payment_date->toDateString(), $days->stoppedDates, true))->count(),
            countedDaysWithoutPayment: collect($days->countedDates)->diff($paidDates)->count(),
            countedDates: $days->countedDates,
            pendingOnCountedDays: $pendingOnCounted->count(),
            pendingOnCountedAmount: (float) $pendingOnCounted->sum('net_amount'),
            duplicatePayments: ($onCounted = $live->filter(fn ($p) => in_array($p->payment_date->toDateString(), $days->countedDates, true)))->count()
                - $onCounted->map(fn ($p) => $p->payment_date->toDateString())->unique()->count(),
            failedPayments: $monthPayments->where('status', 'failed')->count(),
        );
    }

    /** @return array{0: Carbon, 1: Carbon} les jours du mois compris dans le contrat, jusqu'à la borne */
    private function range(string $monthKey): array
    {
        $monthStart = Carbon::parse($monthKey.'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $contractStart = $this->contract->start_date->copy()->startOfDay();
        $bound = $this->bound();
        $end = $bound->lt($monthEnd) ? $bound : $monthEnd;
        // Aujourd'hui n'est pas fini : un jour à comptabiliser n'entre qu'une fois son paiement
        // né (23:30), sinon l'estimation et le brouillon du mois en cours montrent un écart
        // qui n'en est pas un (essai staging du 2026-10-22). Un jour d'arrêt compte dès le matin.
        if ($end->eq($this->today) && ! $this->paidToday()
            && ContractMonthCalendar::classifyDay($end, $this->pauses) === 'counted') {
            $end = $end->copy()->subDay();
        }

        // Comparaisons explicites : `max()` et `min()` de PHP ne comparent pas des
        // instances Carbon de façon fiable.
        return [
            $contractStart->gt($monthStart) ? $contractStart : $monthStart,
            $end,
        ];
    }

    /** Un paiement non annulé existe-t-il pour aujourd'hui ? Un annulé n'a rien fait naître. */
    private function paidToday(): bool
    {
        return $this->payments->contains(fn ($p) => $p->status !== 'cancelled' && $p->payment_date?->isSameDay($this->today));
    }
}
