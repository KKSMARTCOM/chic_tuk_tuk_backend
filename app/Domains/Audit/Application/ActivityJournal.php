<?php

namespace App\Domains\Audit\Application;

use App\Domains\Audit\Domain\ActivityEvent;
use App\Domains\Workforce\Domain\Enums\DriverContractEndReason;
use App\Models\Announcement;
use App\Models\Driver;
use App\Models\DriverContract;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Models\LeaveRequest;
use App\Models\GlossaryTerm;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Qui a fait quoi — le journal d'activité (2026-09-29).
 *
 * TOUT passe par ici, sur le modèle du `Notifier` : une méthode par événement, la phrase
 * écrite noir sur blanc. Répondre à « qu'est-ce qui est tracé ? » se fait en lisant ce
 * fichier, pas le dépôt entier.
 *
 * ## Où l'appeler
 *
 * ⚠️ Depuis les CONTRÔLEURS pour un geste fait par quelqu'un, pas depuis les actions.
 * C'est le contrôleur qui connaît l'intention : l'affectation d'un agent par
 * l'administrateur passe par `AcceptBooking`, exactement comme une course prise par
 * l'agent — tracer dans l'action écrirait « Koffi a accepté » quand Awa a affecté. Les
 * tâches planifiées, sans contrôleur, tracent depuis leur action, au nom du « Système ».
 *
 * Toujours APRÈS l'action réussie, jamais dedans : une ligne écrite dans une transaction
 * annulée raconterait ce qui n'a pas eu lieu.
 *
 * ## Ce qui est stocké
 *
 * `description` est la phrase SANS son auteur (« a affecté Koffi à la course
 * CTT-4F2A ») ; l'auteur est dans `properties.actor`, figé au moment de l'action — un
 * compte renommé ou supprimé ne réécrit pas l'histoire. Le front affiche « {actor}
 * {description} ». `properties.ip` quand l'action vient d'une requête.
 *
 * ## Deux étages (2026-12)
 *
 * La PLOMBERIE (`record()`, `changes()`, `money()`) sert à tous les domaines. Les méthodes
 * d'événement quittent ce fichier pour le `{Domaine}Journal` de leur domaine, au fil du
 * rangement (2026-12-04) : celles qui restent ici sont celles des domaines pas
 * encore rangés.
 *
 * ⚠️ Le journal n'échoue jamais bruyamment : une trace est un effet de bord, elle ne doit
 * pas pouvoir faire échouer une affectation ou un paiement. Les échecs vont au journal
 * applicatif.
 */
final class ActivityJournal
{
    public const SYSTEM = 'Système';

    // ----- Agents -------------------------------------------------------------------------

    public function driverContractUpdated(DriverContract $contract): void
    {
        $this->record(
            ActivityEvent::DriverContractUpdated,
            $contract,
            "a modifié le contrat de {$this->driverName($contract->driver)}",
        );
    }

    public function driverContractEnded(DriverContract $contract, ?string $reason): void
    {
        $label = DriverContractEndReason::tryFrom((string) $reason)?->label();

        $this->record(
            ActivityEvent::DriverContractEnded,
            $contract,
            "a terminé le contrat de {$this->driverName($contract->driver)}".($label ? " ({$label})" : ''),
            ['reason' => $reason],
        );
    }

    public function driverContractReopened(DriverContract $contract): void
    {
        $this->record(
            ActivityEvent::DriverContractReopened,
            $contract,
            "a annulé la fin du contrat de {$this->driverName($contract->driver)}",
        );
    }

    public function driverContractDeleted(string $contractId, ?Driver $driver): void
    {
        $this->record(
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
        $this->record(ActivityEvent::LeaveRequested, $leave, "a demandé une pause {$this->leavePeriod($leave)}");
    }

    public function leaveApproved(LeaveRequest $leave): void
    {
        $this->record(ActivityEvent::LeaveApproved, $leave, "a validé {$this->leaveLabel($leave)}");
    }

    public function leaveRejected(LeaveRequest $leave, ?string $reason): void
    {
        $this->record(
            ActivityEvent::LeaveRejected,
            $leave,
            "a refusé {$this->leaveLabel($leave)}".($reason ? " : « {$reason} »" : ''),
            ['reason' => $reason],
        );
    }

    public function leaveEnded(LeaveRequest $leave): void
    {
        $this->record(ActivityEvent::LeaveEnded, $leave, "a mis fin à {$this->leaveLabel($leave)}");
    }

    /** Une pause saisie par l'administrateur : en cours, ou passée (historique). */
    public function leaveAdded(LeaveRequest $leave, bool $historical): void
    {
        $this->record(
            ActivityEvent::LeaveAdded,
            $leave,
            ($historical ? 'a saisi une pause passée de ' : 'a posé une pause en cours pour ')
                .$this->driverName($leave->driver).' '.$this->leavePeriod($leave),
        );
    }

    public function leaveCorrected(LeaveRequest $leave): void
    {
        $this->record(ActivityEvent::LeaveCorrected, $leave, "a corrigé {$this->leaveLabel($leave)}");
    }

    /** Le libellé est calculé AVANT la suppression. */
    public function leaveDeleted(string $leaveId, string $leaveLabel): void
    {
        $this->record(ActivityEvent::LeaveDeleted, null, "a supprimé {$leaveLabel}", ['leave_id' => $leaveId]);
    }

    /** Tâche planifiée : UNE ligne par passage, et seulement s'il a démarré quelque chose. */
    public function leavesStarted(int $count): void
    {
        $this->record(
            ActivityEvent::LeavesStarted,
            null,
            $count === 1 ? 'a démarré 1 pause d\'agent arrivée à sa date' : "a démarré {$count} pauses d'agents arrivées à leur date",
            ['count' => $count],
            actor: self::SYSTEM,
        );
    }

    /** « la pause de Koffi Mensah (5 jours à partir du 03/10/2026) » */
    public function leaveLabel(LeaveRequest $leave): string
    {
        return "la pause de {$this->driverName($leave->driver)} {$this->leavePeriod($leave)}";
    }

    // ----- Communiqués -------------------------------------------------------

    public function announcementSent(Announcement $announcement, int $recipients): void
    {
        $this->record(ActivityEvent::AnnouncementSent, $announcement,
            "a envoyé le communiqué « {$announcement->title} » à {$recipients} destinataire(s)",
            ['recipients' => $recipients]);
    }

    /** Une relance des non-lus, ou d'une sélection (2026-11-04) ; le mot reste dans `properties`. */
    public function announcementReminded(Announcement $announcement, int $recipients, bool $selection = false, ?string $note = null): void
    {
        $who = $selection ? 'destinataire(s) choisi(s)' : 'non-lu(s)';
        $this->record(ActivityEvent::AnnouncementReminded, $announcement,
            "a relancé {$recipients} {$who} du communiqué « {$announcement->title} »",
            ['recipients' => $recipients, 'selection' => $selection, 'note' => $note]);
    }

    public function announcementRecipientsAdded(Announcement $announcement, int $recipients): void
    {
        $this->record(ActivityEvent::AnnouncementRecipientsAdded, $announcement,
            "a ajouté {$recipients} destinataire(s) au communiqué « {$announcement->title} »",
            ['recipients' => $recipients]);
    }

    /** Sur le NOUVEAU brouillon, l'original dans `properties` (2026-11-04). */
    public function announcementDuplicated(Announcement $draft, Announcement $original): void
    {
        $this->record(ActivityEvent::AnnouncementDuplicated, $draft,
            "a dupliqué le communiqué « {$original->title} »",
            ['original_id' => $original->id]);
    }

    public function announcementWithdrawn(Announcement $announcement): void
    {
        $this->record(ActivityEvent::AnnouncementWithdrawn, $announcement,
            "a retiré le communiqué « {$announcement->title} »");
    }

    public function announcementDeleted(string $title): void
    {
        $this->record(ActivityEvent::AnnouncementDeleted, null,
            "a supprimé le brouillon de communiqué « {$title} »");
    }

    private function leavePeriod(LeaveRequest $leave): string
    {
        $days = (int) $leave->requested_days;

        return '('.$days.' jour'.($days > 1 ? 's' : '').' à partir du '.$leave->start_date?->format('d/m/Y').')';
    }

    // ----- Flotte ------------------------------------------------------------------------
    //
    // Le statut et les pauses d'un véhicule ne s'écrivent plus à la main depuis le 2026-10-21 :
    // `vehicle.status_changed` et `vehicle.pause_*` ne nomment plus que des lignes anciennes.

    public function vehicleCreated(Vehicle $vehicle): void
    {
        $this->record(ActivityEvent::VehicleCreated, $vehicle, "a ajouté le véhicule {$vehicle->vehicle_number}");
    }

    public function vehicleUpdated(Vehicle $vehicle): void
    {
        $this->record(ActivityEvent::VehicleUpdated, $vehicle, "a modifié le véhicule {$vehicle->vehicle_number}");
    }

    public function vehicleDeleted(string $vehicleId, string $vehicleNumber): void
    {
        $this->record(
            ActivityEvent::VehicleDeleted,
            null,
            "a supprimé le véhicule {$vehicleNumber}",
            ['vehicle_id' => $vehicleId, 'vehicle_number' => $vehicleNumber],
        );
    }

    public function vehicleContractCreated(VehicleContract $contract): void
    {
        $this->record(
            ActivityEvent::VehicleContractCreated,
            $contract->vehicle,
            "a créé le contrat de {$contract->contract_months} mois du véhicule {$contract->vehicle?->vehicle_number}",
            ['contract_id' => $contract->id],
        );
    }

    public function internalAssignmentCreated(InternalAssignment $assignment): void
    {
        $assignment->loadMissing('driver.user', 'vehicleContract.vehicle');
        $this->record(
            ActivityEvent::InternalAssignmentCreated,
            $assignment->vehicleContract,
            "a affecté {$this->driverName($assignment->driver)} en interne sur {$assignment->vehicleContract?->vehicle?->vehicle_number}",
            ['internal_assignment_id' => $assignment->id, 'start_date' => $assignment->start_date->toDateString()],
        );
    }

    /** `$successor` : l'agent dont le contrat a terminé l'affectation, s'il y en a un. */
    public function internalAssignmentEnded(InternalAssignment $assignment, ?Driver $successor = null): void
    {
        $assignment->loadMissing('driver.user', 'vehicleContract.vehicle');
        $vehicle = $assignment->vehicleContract?->vehicle?->vehicle_number;
        $description = $successor
            ? "l'affectation interne de {$this->driverName($assignment->driver)} sur {$vehicle} a été terminée par le contrat de {$this->driverName($successor)}"
            : "a terminé l'affectation interne de {$this->driverName($assignment->driver)} sur {$vehicle}";

        $this->record(
            ActivityEvent::InternalAssignmentEnded,
            $assignment->vehicleContract,
            $description,
            ['internal_assignment_id' => $assignment->id, 'end_date' => $assignment->end_date?->toDateString()],
        );
    }

    // ----- Préparation du véhicule (2026-10-20) — objet : le contrat ------------------------

    public function preparationStepDone(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepDone, $step, "a coché « {$step->label} » (faite le {$step->done_on?->format('d/m/Y')})");
    }

    public function preparationStepRedated(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepRedated, $step, "a daté « {$step->label} » du {$step->done_on?->format('d/m/Y')}");
    }

    public function preparationStepUndone(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepUndone, $step, "a décoché « {$step->label} »");
    }

    public function preparationStepAdded(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationStepAdded, $step, "a ajouté l'étape « {$step->label} »");
    }

    public function preparationStepRenamed(VehicleContractPreparationStep $step, string $previous): void
    {
        $this->preparation(ActivityEvent::PreparationStepRenamed, $step, "a renommé l'étape « {$previous} » en « {$step->label} »");
    }

    public function preparationStepRemoved(VehicleContract $contract, string $label): void
    {
        $contract->loadMissing('vehicle');
        $this->record(ActivityEvent::PreparationStepRemoved, $contract, "a retiré l'étape « {$label} » de la préparation de {$contract->vehicle?->vehicle_number}", ['label' => $label]);
    }

    public function preparationProofAttached(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationProofAttached, $step, "a joint une preuve à « {$step->label} »");
    }

    public function preparationProofRemoved(VehicleContractPreparationStep $step): void
    {
        $this->preparation(ActivityEvent::PreparationProofRemoved, $step, "a retiré la preuve de « {$step->label} »");
    }

    private function preparation(ActivityEvent $event, VehicleContractPreparationStep $step, string $what): void
    {
        $contract = $step->vehicleContract()->with('vehicle')->first();
        $this->record($event, $contract, "{$what} sur la préparation de {$contract?->vehicle?->vehicle_number}", [
            'step_id' => $step->id, 'label' => $step->label, 'done_on' => $step->done_on?->toDateString(),
        ]);
    }

    public function vehicleContractActivated(VehicleContract $contract, Driver $driver): void
    {
        $contract->loadMissing('vehicle');
        $driver->loadMissing('user');
        $this->record(
            ActivityEvent::VehicleContractActivated,
            $contract,
            "le contrat de {$contract->vehicle?->vehicle_number} a commencé le {$contract->start_date->format('d/m/Y')} avec {$this->driverName($driver)}",
            ['start_date' => $contract->start_date->toDateString()],
        );
    }

    /** @param  'revenue'|'charges'  $target */
    public function vehicleContractTargetReached(VehicleContract $contract, string $target, string $monthKey): void
    {
        $contract->loadMissing('vehicle');
        $what = $target === 'revenue' ? 'le revenu total' : 'le total des charges';
        $this->record(
            ActivityEvent::VehicleContractTargetReached,
            $contract,
            "{$what} de {$contract->vehicle?->vehicle_number} est atteint (fiche de ".Carbon::parse($monthKey.'-01')->translatedFormat('F Y').')',
            ['target' => $target, 'month' => $monthKey],
        );
    }

    public function vehicleContractCompleted(VehicleContract $contract): void
    {
        $contract->loadMissing('vehicle');
        $this->record(
            ActivityEvent::VehicleContractCompleted,
            $contract,
            "a soldé le contrat de {$contract->vehicle?->vehicle_number} au {$contract->end_date->format('d/m/Y')}",
            ['end_date' => $contract->end_date->toDateString()],
        );
    }

    public function vehicleContractUpdated(VehicleContract $contract): void
    {
        $this->record(
            ActivityEvent::VehicleContractUpdated,
            $contract->vehicle,
            "a modifié le contrat du véhicule {$contract->vehicle?->vehicle_number}",
            ['contract_id' => $contract->id],
        );
    }

    public function vehicleContractInvestedAmountUpdated(VehicleContract $contract, ?float $previous, float $amount): void
    {
        $contract->loadMissing('vehicle');
        $from = $previous !== null ? number_format($previous, 0, ',', ' ').' F' : 'aucun';
        $this->record(
            ActivityEvent::VehicleContractInvestedAmountUpdated,
            $contract,
            "a corrigé le montant investi du contrat de {$contract->vehicle?->vehicle_number} : {$from} → ".number_format($amount, 0, ',', ' ').' F',
            ['previous' => $previous, 'invested_amount' => $amount],
        );
    }

    public function vehicleContractDeleted(string $contractId, ?Vehicle $vehicle): void
    {
        $this->record(
            ActivityEvent::VehicleContractDeleted,
            $vehicle,
            "a supprimé un contrat du véhicule {$vehicle?->vehicle_number}",
            ['contract_id' => $contractId],
        );
    }

    // ----- Le glossaire des propriétaires (2026-10-30) : jamais le texte d'une définition ------

    public function glossaryTermCreated(GlossaryTerm $term): void
    {
        $this->record(ActivityEvent::GlossaryTermCreated, $term, "a ajouté le terme « {$term->term} » au glossaire");
    }

    public function glossaryTermUpdated(GlossaryTerm $term): void
    {
        $this->record(ActivityEvent::GlossaryTermUpdated, $term, "a modifié le terme « {$term->term} » du glossaire");
    }

    public function glossaryTermVisibility(GlossaryTerm $term): void
    {
        $this->record($term->is_visible ? ActivityEvent::GlossaryTermShown : ActivityEvent::GlossaryTermHidden, $term,
            ($term->is_visible ? 'a montré' : 'a masqué')." le terme « {$term->term} » aux propriétaires");
    }

    public function glossaryTermDeleted(string $term): void
    {
        $this->record(ActivityEvent::GlossaryTermDeleted, null, "a supprimé le terme « {$term} » du glossaire");
    }

    // ----- Réglages ----------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function contractTermsUpdated(array $before, array $after): void
    {
        $this->record(ActivityEvent::ContractTermsUpdated, null, 'a modifié les réglages des contrats propriétaires', $this->changes($before, $after));
    }

    /**
     * Les seules étapes changées (2026-10-20) : une ligne `step:{id}` par
     * étape ajoutée (de null), retirée (vers null) ou renommée, et `order` quand les étapes gardées
     * ont changé de place.
     *
     * @param  list<array{id: string, label: string}>  $before
     * @param  list<array{id: string, label: string}>  $after
     */
    public function preparationStepsUpdated(array $before, array $after): void
    {
        $old = collect($before)->pluck('label', 'id');
        $new = collect($after)->pluck('label', 'id');
        $changes = [];
        foreach ($new as $id => $label) {
            if (($old[$id] ?? null) !== $label) {
                $changes["step:{$id}"] = ['from' => $old[$id] ?? null, 'to' => $label];
            }
        }
        foreach ($old as $id => $label) {
            if (! $new->has($id)) {
                $changes["step:{$id}"] = ['from' => $label, 'to' => null];
            }
        }
        $kept = fn ($steps, $other) => $steps->keys()->filter(fn ($id) => $other->has($id))->values()->all();
        if ($kept($old, $new) !== $kept($new, $old)) {
            $changes['order'] = ['from' => $old->values()->all(), 'to' => $new->values()->all()];
        }

        $this->record(ActivityEvent::PreparationStepsUpdated, null, 'a modifié les étapes de préparation par défaut', $changes ? ['changes' => $changes] : []);
    }

    // ----- Plomberie ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $properties
     * @param  string|null  $actor  l'auteur affiché ; par défaut, l'utilisateur de la requête,
     *                              sinon « Système ». Vide pour une ligne sans auteur.
     */
    public function record(
        ActivityEvent $event,
        ?Model $subject,
        string $description,
        array $properties = [],
        ?User $causer = null,
        ?string $actor = null,
    ): void {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            $causer ??= $request?->user() instanceof User ? $request->user() : null;
            $actor ??= $causer?->name ?? self::SYSTEM;

            $entry = activity('activity')
                ->event($event->value)
                ->withProperties(array_filter([
                    'actor' => $actor,
                    'ip' => $request?->ip(),
                    ...$properties,
                ], fn ($value) => $value !== null && $value !== ''));

            if ($causer) {
                $entry->causedBy($causer);
            }
            if ($subject) {
                $entry->performedOn($subject);
            }

            $entry->log($description);
        } catch (\Throwable $e) {
            Log::error('Journal d\'activité : trace non écrite ('.$event->value.') : '.$e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Les seuls champs qui ont changé, avant et après.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{changes?: array<string, array{from: mixed, to: mixed}>}
     */
    public function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) != $value) {
                $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
            }
        }

        return $changes ? ['changes' => $changes] : [];
    }

    public function money(mixed $amount): string
    {
        return number_format((float) $amount, 0, ',', ' ').' FCFA';
    }

    private function driverName(?Driver $driver): string
    {
        return $driver?->user?->name ?? 'un agent';
    }
}
