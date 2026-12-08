<?php

namespace App\Domains\Notification\Application;

use App\Models\Announcement;
use App\Models\LeaveRequest;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;

/**
 * Qui est prévenu de quoi — la table de routage des notifications.
 *
 * TOUT passe par ici. C'est délibéré : éparpiller des appels d'envoi dans les actions
 * rendrait impossible de répondre à « qui reçoit quoi ? » autrement qu'en relisant le
 * dépôt entier, et personne ne le ferait. Une méthode par événement, le destinataire
 * écrit noir sur blanc.
 *
 * Depuis le rangement par domaine (2026-12), les événements d'un domaine rangé vivent dans
 * sa propre classe, sur le même modèle (`BookingNotifications`, `FinanceNotifications`) ; restent ici ceux des
 * domaines pas encore rangés.
 *
 * ## La règle, telle qu'elle a été arrêtée le 2026-09-21
 *
 * | Événement                        | Destinataire                       |
 * |----------------------------------|------------------------------------|
 * | Réservations, inscriptions       | voir `BookingNotifications`        |
 * | Demande de pause déposée         | les administrateurs                |
 * | Pause validée / refusée          | l'agent concerné                   |
 * | Véhicule mis en pause / reprise  | le propriétaire du véhicule        |
 * | Véhicule immobilisé (départ)     | le propriétaire du véhicule        |
 * | Paiements, versements, fiches     | voir `FinanceNotifications`        |
 * | Communiqué envoyé / relancé       | ses destinataires (arrêtés à l'envoi) |
 *
 * ⚠️ « Les administrateurs sont prévenus de toutes les actions agent » ne veut PAS dire
 * qu'ils reçoivent tout : une pause validée ne leur revient pas, puisque c'est l'un
 * d'eux qui vient de la valider. Un accusé de réception de sa propre action est du bruit,
 * et le bruit finit par faire couper les notifications.
 *
 * ## Les destinations
 *
 * Les notifications destinées aux ADMINISTRATEURS n'en portaient aucune tant que leur
 * espace n'existait pas dans le front Nuxt : une destination qui mène à un écran
 * inexistant est pire qu'aucune destination. Les écrans de RÉSERVATIONS et de PAUSES
 * ayant été livrés le 2026-09-22, leurs notifications pointent désormais dessus.
 *
 * ⚠️ N'ajouter une destination qu'une fois l'écran EN LIGNE, pas une fois écrit : le
 * backend se déploie avant le front, et une notification partie entre les deux mènerait
 * à un 404 que personne ne saurait expliquer.
 */
final class Notifier
{
    public function __construct(private readonly NotificationChannel $channel) {}

    // ----- Pauses agent ------------------------------------------------------

    /** Un agent dépose une demande : les administrateurs ont à la traiter. */
    public function leaveRequested(LeaveRequest $demande): void
    {
        $agent = $demande->driver?->user;

        // La file des demandes n'est plus au menu depuis le 2026-09-22, mais sa route
        // existe toujours : c'est bien là qu'on tranche une demande.
        $this->channel->versLesAdmins(
            'Nouvelle demande de pause',
            $this->channel->nomDe($agent).' demande '.$demande->requested_days.' jour(s) à partir du '
                .$this->channel->jour($demande->start_date),
            'info',
        );
    }

    /**
     * Une demande est validée : l'AGENT est prévenu, pas les administrateurs.
     *
     * ⚠️ C'est un administrateur qui vient de valider : lui renvoyer l'information, ainsi
     * qu'à ses collègues, serait un accusé de réception de sa propre action.
     */
    public function leaveApproved(LeaveRequest $demande): void
    {
        $this->channel->vers(
            $demande->driver?->user,
            'Votre pause est validée',
            'Elle commence le '.$this->channel->jour($demande->start_date)
                .' — '.$demande->requested_days.' jour(s).',
            'success',
            '/driver/leaves',
        );
    }

    public function leaveRejected(LeaveRequest $demande): void
    {
        $this->channel->vers(
            $demande->driver?->user,
            'Votre demande de pause est refusée',
            $demande->rejection_reason
                ? 'Motif : '.$demande->rejection_reason
                : 'Contactez un administrateur pour en connaître la raison.',
            'error',
            '/driver/leaves',
        );
    }

    // ----- Pauses véhicule ---------------------------------------------------

    /**
     * Un véhicule est mis en pause : son PROPRIÉTAIRE est prévenu, avec le motif.
     *
     * Le motif est le cœur du message : un propriétaire qui voit son véhicule à l'arrêt
     * sans savoir pourquoi appelle l'administration, et c'est précisément cet appel que
     * la notification remplace.
     */
    public function vehiclePaused(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Véhicule en pause',
            $this->channel->immatriculation($vehicule).' est en pause depuis le '.$this->channel->jour($pause->start_date)
                .' — motif : '.$pause->reason_label
                .($pause->reason_notes ? " ({$pause->reason_notes})" : ''),
            'warning',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    /**
     * L'agent est parti (2026-11-03) : le véhicule n'est pas « en pause », il est IMMOBILISÉ en
     * attente d'un nouvel agent. Son PROPRIÉTAIRE est prévenu, sans le motif du départ, qui
     * regarde l'agent.
     */
    public function vehicleImmobilized(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Véhicule immobilisé',
            $this->channel->immatriculation($vehicule).' est immobilisé depuis le '.$this->channel->jour($pause->start_date)
                .', en attente d\'un nouvel agent.',
            'warning',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    /**
     * Le départ d'un agent était une erreur, l'administrateur l'a annulé (2026-10-21) : le
     * véhicule, que le propriétaire voyait immobilisé, est de nouveau en service.
     */
    public function vehicleBackAfterReopen(Vehicle $vehicle): void
    {
        $this->channel->vers(
            $vehicle->owner,
            'Reprise du véhicule',
            $this->channel->immatriculation($vehicle).' est de nouveau en service : le départ de son agent a été annulé.',
            'success',
            "/owner/vehicles/{$vehicle->id}",
        );
    }

    public function vehiclePauseEnded(VehiclePause $pause): void
    {
        $vehicule = $pause->vehicle;

        $this->channel->vers(
            $vehicule?->owner,
            'Reprise du véhicule',
            $this->channel->immatriculation($vehicule).' a repris du service le '.$this->channel->jour($pause->end_date).'.',
            'success',
            $vehicule ? "/owner/vehicles/{$vehicule->id}/pauses" : null,
        );
    }

    // ----- Contrats propriétaires --------------------------------------------

    /** Une étape de préparation cochée : le propriétaire suit son véhicule (2026-10-20). */
    public function preparationStepDone(VehicleContractPreparationStep $step): void
    {
        $vehicle = $step->vehicleContract?->vehicle;
        // « Installation… » devient « installation… », mais un sigle garde sa capitale : « GPS… » (M-8).
        $second = mb_substr($step->label, 1, 1);
        $label = $second !== '' && $second === mb_strtoupper($second) && $second !== mb_strtolower($second)
            ? $step->label
            : mb_strtolower(mb_substr($step->label, 0, 1)).mb_substr($step->label, 1);

        $this->channel->vers(
            $vehicle?->owner,
            'Préparation de votre véhicule',
            ($vehicle?->vehicle_number ?? '').' : '.$label.', faite le '.$step->done_on?->format('d/m/Y').'.',
            'info',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    /** Le contrat en attente a commencé : le véhicule roule pour son propriétaire (2026-10-09). */
    public function vehicleInService(VehicleContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Véhicule en service',
            'Votre véhicule '.($vehicle?->vehicle_number ?? '').' est en service depuis le '.$contract->start_date->format('d/m/Y').'.',
            'success',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    /** Le contrat soldé par l'admin (2026-10-12). */
    public function vehicleContractSettled(VehicleContract $contract): void
    {
        $vehicle = $contract->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Contrat terminé',
            'Le contrat de votre véhicule '.($vehicle?->vehicle_number ?? '').' a pris fin le '.$contract->end_date->format('d/m/Y').'.',
            'success',
            $vehicle ? "/owner/vehicles/{$vehicle->id}" : null,
        );
    }

    // ----- Communiqués -------------------------------------------------------

    /**
     * Un communiqué arrive chez l'un de ses destinataires (2026-10-13).
     *
     * ⚠️ Un appel PAR destinataire, depuis le job `DeliverAnnouncement` : la liste a été
     * arrêtée à l'envoi, et ce n'est pas au Notifier de la recalculer. `announcement_id`
     * dans la charge permet de marquer la cloche lue quand le communiqué est ouvert.
     */
    public function announcementPublished(Announcement $announcement, User $user): void
    {
        $this->versCommunique($user, 'Nouveau communiqué', $announcement);
    }

    /**
     * La relance d'un communiqué, aux non-lus ou aux destinataires choisis (2026-11-04) :
     * « Rappel : {titre} », et le mot de rappel pour texte quand il y en a un.
     */
    public function announcementReminder(Announcement $announcement, User $user): void
    {
        $this->versCommunique($user, 'Rappel : '.$announcement->title, $announcement, $announcement->last_reminder_note);
    }

    private function versCommunique(User $user, string $titre, Announcement $announcement, ?string $texte = null): void
    {
        $this->channel->sansCasser(fn () => $this->channel->push()->sendToUser($user, $titre, $texte ?? $announcement->title, [
            'type' => 'info',
            'url' => "/announcements/{$announcement->id}",
            'announcement_id' => $announcement->id,
        ]));
    }
}
