<?php

namespace App\Domains\Workforce\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Workforce\Domain\Enums\DriverContractEndReason;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;

/**
 * Les traces de Workforce (2026-12) : contrats des agents et leurs pauses. Sorties mot pour
 * mot de `ActivityJournal`, qui garde la plomberie (`record()`, `changes()`). Les traces des
 * COMPTES agents restent à `IdentityJournal`.
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie ; une tâche planifiée
 * trace depuis son action, au nom du « Système », et une seule ligne par passage.
 */
final class WorkforceJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    // ----- Agents -------------------------------------------------------------------------

    public function driverContractUpdated(DriverContract $contract): void
    {
        $this->journal->record(
            ActivityEvent::DriverContractUpdated,
            $contract,
            "a modifié le contrat de {$this->driverName($contract->driver)}",
        );
    }

    public function driverContractEnded(DriverContract $contract, ?string $reason): void
    {
        $label = DriverContractEndReason::tryFrom((string) $reason)?->label();

        $this->journal->record(
            ActivityEvent::DriverContractEnded,
            $contract,
            "a terminé le contrat de {$this->driverName($contract->driver)}".($label ? " ({$label})" : ''),
            ['reason' => $reason],
        );
    }

    public function driverContractReopened(DriverContract $contract): void
    {
        $this->journal->record(
            ActivityEvent::DriverContractReopened,
            $contract,
            "a annulé la fin du contrat de {$this->driverName($contract->driver)}",
        );
    }

    public function driverContractStartConfirmed(DriverContract $contract, int $generated): void
    {
        $this->journal->record(
            ActivityEvent::DriverContractStartConfirmed,
            $contract,
            "a confirmé le début du contrat de {$this->driverName($contract->driver)} au {$contract->start_date->format('d/m/Y')}"
                .($generated > 0 ? " ({$generated} paiement(s) des jours passés générés)" : ''),
            ['start_date' => $contract->start_date->toDateString(), 'generated_payments' => $generated],
        );
    }

    public function driverContractStartPostponed(DriverContract $contract, string $previousDate): void
    {
        $this->journal->record(
            ActivityEvent::DriverContractStartPostponed,
            $contract,
            "a reporté le début prévu du contrat de {$this->driverName($contract->driver)} au {$contract->start_date->format('d/m/Y')}",
            ['previous_start_date' => $previousDate, 'start_date' => $contract->start_date->toDateString()],
        );
    }

    public function driverContractDeleted(string $contractId, ?Driver $driver): void
    {
        $this->journal->record(
            ActivityEvent::DriverContractDeleted,
            $driver,
            "a supprimé un contrat de {$this->driverName($driver)}",
            ['contract_id' => $contractId],
        );
    }

    // ----- Pauses des agents -------------------------------------------------------------

    /** L'agent demande lui-même une pause, depuis son espace. */
    public function leaveRequested(LeaveRequest $leave): void
    {
        $this->journal->record(ActivityEvent::LeaveRequested, $leave, "a demandé une pause {$this->leavePeriod($leave)}");
    }

    public function leaveApproved(LeaveRequest $leave): void
    {
        $this->journal->record(ActivityEvent::LeaveApproved, $leave, "a validé {$this->leaveLabel($leave)}");
    }

    public function leaveRejected(LeaveRequest $leave, ?string $reason): void
    {
        $this->journal->record(
            ActivityEvent::LeaveRejected,
            $leave,
            "a refusé {$this->leaveLabel($leave)}".($reason ? " : « {$reason} »" : ''),
            ['reason' => $reason],
        );
    }

    public function leaveEnded(LeaveRequest $leave): void
    {
        $this->journal->record(ActivityEvent::LeaveEnded, $leave, "a mis fin à {$this->leaveLabel($leave)}");
    }

    /** Une pause saisie par l'administrateur : en cours, ou passée (historique). */
    public function leaveAdded(LeaveRequest $leave, bool $historical): void
    {
        $this->journal->record(
            ActivityEvent::LeaveAdded,
            $leave,
            ($historical ? 'a saisi une pause passée de ' : 'a posé une pause en cours pour ')
                .$this->driverName($leave->driver).' '.$this->leavePeriod($leave),
        );
    }

    public function leaveCorrected(LeaveRequest $leave): void
    {
        $this->journal->record(ActivityEvent::LeaveCorrected, $leave, "a corrigé {$this->leaveLabel($leave)}");
    }

    /** Le libellé est calculé AVANT la suppression. */
    public function leaveDeleted(string $leaveId, string $leaveLabel): void
    {
        $this->journal->record(ActivityEvent::LeaveDeleted, null, "a supprimé {$leaveLabel}", ['leave_id' => $leaveId]);
    }

    /** Tâche planifiée : UNE ligne par passage, et seulement s'il a démarré quelque chose. */
    public function leavesStarted(int $count): void
    {
        $this->journal->record(
            ActivityEvent::LeavesStarted,
            null,
            $count === 1 ? 'a démarré 1 pause d\'agent arrivée à sa date' : "a démarré {$count} pauses d'agents arrivées à leur date",
            ['count' => $count],
            actor: ActivityJournal::SYSTEM,
        );
    }

    /** « la pause de Koffi Mensah (5 jours à partir du 03/10/2026) » */
    public function leaveLabel(LeaveRequest $leave): string
    {
        return "la pause de {$this->driverName($leave->driver)} {$this->leavePeriod($leave)}";
    }

    private function leavePeriod(LeaveRequest $leave): string
    {
        $days = (int) $leave->requested_days;

        return '('.$days.' jour'.($days > 1 ? 's' : '').' à partir du '.$leave->start_date?->format('d/m/Y').')';
    }

    private function driverName(?Driver $driver): string
    {
        return $driver?->user?->name ?? 'un agent';
    }
}
