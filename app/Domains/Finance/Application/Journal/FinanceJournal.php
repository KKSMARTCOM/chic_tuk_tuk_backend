<?php

namespace App\Domains\Finance\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Les traces de Finance (2026-12) : paiements, commissions, versements au propriétaire et
 * fiches de rémunération. Sorties mot pour mot de `ActivityJournal`, qui garde la plomberie
 * (`record()`, `changes()`, `money()`).
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie ; une tâche
 * planifiée trace depuis son action, au nom du « Système », en UNE ligne par passage.
 */
final class FinanceJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    // ----- Paiements et commissions ------------------------------------------------------

    public function paymentCreated(Payment $payment): void
    {
        $this->journal->record(ActivityEvent::PaymentCreated, $payment, "a enregistré {$this->paymentLabel($payment)}");
    }

    public function paymentUpdated(Payment $payment): void
    {
        $this->journal->record(ActivityEvent::PaymentUpdated, $payment, "a modifié {$this->paymentLabel($payment)}");
    }

    public function paymentValidated(Payment $payment): void
    {
        $this->journal->record(ActivityEvent::PaymentValidated, $payment, "a validé {$this->paymentLabel($payment)}");
    }

    public function paymentCancelled(Payment $payment): void
    {
        $this->journal->record(ActivityEvent::PaymentCancelled, $payment, "a annulé {$this->paymentLabel($payment)}");
    }

    /** Le libellé est calculé AVANT la suppression. */
    public function paymentDeleted(string $paymentId, string $paymentLabel): void
    {
        $this->journal->record(ActivityEvent::PaymentDeleted, null, "a supprimé {$paymentLabel}", ['payment_id' => $paymentId]);
    }

    /**
     * Tâche planifiée : UNE ligne par passage, pas une par paiement — la génération du soir
     * en crée une par contrat actif et par jour ouvré, qui noieraient le journal.
     */
    public function dailyPaymentsGenerated(int $count): void
    {
        $this->journal->record(
            ActivityEvent::DailyPaymentsGenerated,
            null,
            $count === 1 ? 'a généré 1 paiement journalier' : "a généré {$count} paiements journaliers",
            ['count' => $count],
            actor: ActivityJournal::SYSTEM,
        );
    }

    /** UNE ligne par génération sur une période, pas une par paiement (2026-10-01). */
    public function contractPaymentsGenerated(DriverContract $contract, string $from, string $to, int $count, float $total): void
    {
        $period = Carbon::parse($from)->format('d/m/Y').' au '.Carbon::parse($to)->format('d/m/Y');

        $this->journal->record(
            ActivityEvent::ContractPaymentsGenerated,
            $contract,
            "a généré {$count} paiement(s) de {$this->driverName($contract->driver)} ({$this->journal->money($total)}) pour la période du {$period}",
            ['from' => $from, 'to' => $to, 'count' => $count, 'total' => $total],
        );
    }

    /**
     * UNE ligne pour le lot, qui nomme ses véhicules, puis UNE par paiement, rattachée à lui
     * et nommant son agent : sans elles, un lot ne se retrouvait ni depuis un paiement, ni
     * par véhicule ou agent (2026-10-08).
     *
     * @param  Collection<int, Payment>  $payments  chargés avec `driver.user` et `vehicleContract.vehicle`
     */
    public function paymentsValidatedInBatch(Collection $payments, string $collectedOn): void
    {
        $date = Carbon::parse($collectedOn)->format('d/m/Y');
        $total = (float) $payments->sum('net_amount');

        $this->journal->record(
            ActivityEvent::PaymentsBatchValidated,
            null,
            "a validé {$payments->count()} paiement(s) ({$this->journal->money($total)}) encaissés le {$date}{$this->vehicles($payments)}",
            ['count' => $payments->count(), 'total' => $total, 'collected_on' => $collectedOn, 'payment_ids' => $payments->pluck('id')->all()],
        );

        foreach ($payments as $payment) {
            $this->journal->record(
                ActivityEvent::PaymentValidated,
                $payment,
                "a validé {$this->batchPaymentLabel($payment)}, encaissé le {$date} (validation groupée)",
                ['collected_on' => $collectedOn],
            );
        }
    }

    /**
     * Comme la validation groupée : une ligne pour le lot, avec son motif, puis une par
     * paiement (2026-10-08).
     *
     * @param  Collection<int, Payment>  $payments  chargés avec `driver.user` et `vehicleContract.vehicle`
     */
    public function paymentsCancelledInBatch(Collection $payments, string $reason): void
    {
        $total = (float) $payments->sum('net_amount');

        $this->journal->record(
            ActivityEvent::PaymentsBatchCancelled,
            null,
            "a annulé {$payments->count()} paiement(s) ({$this->journal->money($total)}){$this->vehicles($payments)} : {$reason}",
            ['count' => $payments->count(), 'total' => $total, 'reason' => $reason, 'payment_ids' => $payments->pluck('id')->all()],
        );

        foreach ($payments as $payment) {
            $this->journal->record(
                ActivityEvent::PaymentCancelled,
                $payment,
                "a annulé {$this->batchPaymentLabel($payment)} (annulation groupée) : {$reason}",
                ['reason' => $reason],
            );
        }
    }

    /** « — 2FX1662RB, 2GC4662RB » : les véhicules d'un lot, pour la recherche du journal. */
    private function vehicles(Collection $payments): string
    {
        $numbers = $payments->map(fn (Payment $p) => $p->vehicleContract?->vehicle?->vehicle_number)->filter()->unique()->sort()->values();

        return $numbers->isEmpty() ? '' : ' — '.$numbers->implode(', ');
    }

    /** Le libellé d'un paiement, avec son jour et son véhicule : un lot en compte souvent vingt. */
    private function batchPaymentLabel(Payment $payment): string
    {
        $vehicle = $payment->vehicleContract?->vehicle?->vehicle_number;

        return "le paiement du {$payment->payment_date?->format('d/m/Y')} de {$this->journal->money($payment->amount)} de {$this->driverName($payment->driver)}"
            .($vehicle ? " ({$vehicle})" : '');
    }

    public function cancelledPaymentsPurged(int $count, float $total): void
    {
        $this->journal->record(
            ActivityEvent::CancelledPaymentsPurged,
            null,
            "a vidé {$count} paiement(s) de contrat annulé(s) ({$this->journal->money($total)})",
            ['count' => $count, 'total' => $total],
        );
    }

    public function commissionCancelled(Commission $commission): void
    {
        $this->journal->record(
            ActivityEvent::CommissionCancelled,
            $commission,
            "a annulé la commission de {$this->journal->money($commission->amount)} de {$this->driverName($commission->driver)}"
                .($commission->booking ? " (course {$commission->booking->booking_number})" : ''),
        );
    }

    public function paymentLabel(Payment $payment): string
    {
        return "le paiement de {$this->journal->money($payment->amount)} de {$this->driverName($payment->driver)}";
    }

    // ----- Versements au propriétaire -----------------------------------------------------

    public function disbursementRecorded(OwnerDisbursement $d): void
    {
        $this->journal->record(ActivityEvent::DisbursementRecorded, $d, "a enregistré {$this->disbursementLabel($d)}");
    }

    /** @param  array<string, array{from: mixed, to: mixed}>  $changes  les seuls champs changés */
    public function disbursementUpdated(OwnerDisbursement $d, array $changes): void
    {
        $this->journal->record(ActivityEvent::DisbursementUpdated, $d, "a corrigé {$this->disbursementLabel($d)}", $changes ? ['changes' => $changes] : []);
    }

    public function disbursementCancelled(OwnerDisbursement $d): void
    {
        $this->journal->record(ActivityEvent::DisbursementCancelled, $d, "a annulé {$this->disbursementLabel($d)}", ['reason' => $d->cancellation_reason]);
    }

    private function disbursementLabel(OwnerDisbursement $d): string
    {
        $d->loadMissing('contract.vehicle');

        return "le versement de {$this->journal->money($d->amount)} à {$d->contract?->vehicle?->vehicle_number} du {$d->paid_on->format('d/m/Y')}";
    }

    // ----- Fiches de rémunération --------------------------------------------------------

    /**
     * UNE ligne par passage, et aucune quand il n'a rien créé — une relance sans doublon
     * n'a rien à dire. Au nom du « Système » pour la tâche du 1er du mois, de
     * l'administrateur pour une génération à la demande.
     */
    public function remunerationStatementsGenerated(string $monthKey, int $count): void
    {
        $month = Carbon::parse($monthKey.'-01')->locale('fr')->translatedFormat('F Y');

        $this->journal->record(
            ActivityEvent::RemunerationStatementsGenerated,
            null,
            "a créé {$count} brouillon(s) de fiches de rémunération pour {$month}",
            ['month' => $monthKey, 'count' => $count],
        );
    }

    public function remunerationStatementValidated(RemunerationStatement $statement): void
    {
        $this->journal->record(
            ActivityEvent::RemunerationStatementValidated,
            $statement,
            $statement->delivery === 'none'
                ? "a validé sans l'envoyer la fiche de rémunération {$statement->number} de {$this->statementOwner($statement)}"
                : "a validé la fiche de rémunération {$statement->number} de {$this->statementOwner($statement)}",
        );
    }

    /** L'envoi se fait en file, après la validation : c'est le système qui envoie. */
    public function remunerationStatementSent(RemunerationStatement $statement): void
    {
        $this->journal->record(
            ActivityEvent::RemunerationStatementSent,
            $statement,
            "a envoyé la fiche de rémunération {$statement->number} à {$this->statementOwner($statement)}",
            actor: ActivityJournal::SYSTEM,
        );
    }

    /** Envoyer une fiche validée sans envoi, ou la renvoyer : l'envoi lui-même suit, en file. */
    public function remunerationStatementSendRequested(RemunerationStatement $statement, bool $resend): void
    {
        $this->journal->record(
            ActivityEvent::RemunerationStatementSendRequested,
            $statement,
            ($resend ? 'a renvoyé' : 'a envoyé').
                " la fiche de rémunération {$statement->number} à {$this->statementOwner($statement)}",
        );
    }

    /** @param  list<string>  $numbers */
    public function cancelledStatementsPurged(array $numbers): void
    {
        $this->journal->record(
            ActivityEvent::RemunerationStatementsPurged,
            null,
            'a vidé '.count($numbers).' fiche(s) de rémunération annulée(s) : '.implode(', ', $numbers),
            ['numbers' => $numbers],
        );
    }

    public function remunerationStatementCancelled(RemunerationStatement $statement, string $reason): void
    {
        $this->journal->record(
            ActivityEvent::RemunerationStatementCancelled,
            $statement,
            "a annulé la fiche de rémunération {$statement->number} de {$this->statementOwner($statement)} : {$reason}",
        );
    }

    private function statementOwner(RemunerationStatement $statement): string
    {
        return $statement->contract?->vehicle?->owner?->name ?? 'un propriétaire';
    }

    private function driverName(?Driver $driver): string
    {
        return $driver?->user?->name ?? 'un agent';
    }
}
