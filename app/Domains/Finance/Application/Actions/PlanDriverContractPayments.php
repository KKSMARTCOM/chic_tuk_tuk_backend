<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Workforce\Domain\Rules\DriverContractRules;
use App\Shared\Support\BeninDate;
use App\Domains\Finance\Domain\Rules\ContractPaymentPlanner;
use App\Domains\Finance\Domain\Rules\PaymentPlan;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Finance\Domain\Models\Payment;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Le classement d'une période pour un contrat agent, données chargées (2026-10-01).
 *
 * ⚠️ Le contrat véhicule est celui DU CONTRAT AGENT, jamais le contrat actif du véhicule :
 * c'est ce qui rattache les jours d'un agent parti au contrat sur lequel il les a faits.
 * La période est ramenée au début du contrat véhicule et aux dates du contrat agent.
 */
final class PlanDriverContractPayments
{
    public function __invoke(DriverContract $contract, Carbon $from, Carbon $to): PaymentPlan
    {
        // Ni génération sur une période ni aperçu avant le début effectif (2026-12-09).
        DriverContractRules::assertStarted($contract);
        $contract->loadMissing('vehicleContract');
        $vehicleContract = $contract->vehicleContract;
        if ($vehicleContract === null || $vehicleContract->daily_amount === null) {
            throw new ApiException(409, 'CONTRACT_WITHOUT_DAILY_AMOUNT', 'Le contrat propriétaire de cet agent n\'a pas de versement journalier : corrigez le contrat d\'abord.');
        }

        $start = $contract->start_date->gt($vehicleContract->start_date) ? $contract->start_date : $vehicleContract->start_date;
        // Seul le contrat de l'agent borne ses paiements : la fin du contrat propriétaire
        // ne les arrête plus (2026-10-12).
        $end = $contract->end_date;

        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $boundedFrom = $from->lt($start) ? $start->copy()->startOfDay() : $from;
        $boundedTo = $end !== null && $to->gt($end) ? $end->copy()->startOfDay() : $to;
        if ($boundedFrom->gt($boundedTo) || $boundedFrom->gt(BeninDate::startOfToday())) {
            throw ValidationException::withMessages(['from' => 'La période est hors du contrat de l\'agent.']);
        }

        $agentPauses = LeaveRequest::query()
            ->where('driver_contract_id', $contract->id)
            ->whereIn('status', ['ongoing', 'completed'])
            ->get()
            ->map(fn (LeaveRequest $leave) => (object) [
                'start_date' => $leave->start_date,
                'end_date' => $leave->end_date,
                'reason_type' => 'agent_leave',
            ]);

        // Les paiements du CONTRAT VÉHICULE, tous agents confondus : le véhicule ne rapporte
        // qu'une fois par jour. Le jour où un agent part et l'autre arrive, celui déjà payé
        // par l'un n'est pas généré pour l'autre (2026-10-01).
        $payments = Payment::query()
            ->where(fn ($q) => $q->where('vehicle_contract_id', $vehicleContract->id)->orWhere('driver_contract_id', $contract->id))
            ->where('payment_type', 'contract')
            ->whereBetween('payment_date', [$boundedFrom->toDateString(), $boundedTo->toDateString()])
            ->get(['id', 'payment_date', 'status']);

        return ContractPaymentPlanner::plan(
            $boundedFrom, $boundedTo, $start, $end, BeninDate::startOfToday(),
            $vehicleContract->pauses()->get()->concat($agentPauses),
            $payments,
        );
    }
}
