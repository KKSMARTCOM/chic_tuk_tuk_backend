<?php

namespace App\Domains\Notification\Application;

use App\Models\Announcement;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Identity\Domain\Models\User;

/**
 * Qui est prévenu de quoi — la table de routage des notifications.
 *
 * TOUT passe par ici. C'est délibéré : éparpiller des appels d'envoi dans les actions
 * rendrait impossible de répondre à « qui reçoit quoi ? » autrement qu'en relisant le
 * dépôt entier, et personne ne le ferait. Une méthode par événement, le destinataire
 * écrit noir sur blanc.
 *
 * Depuis le rangement par domaine (2026-12), les événements d'un domaine rangé vivent dans
 * sa propre classe, sur le même modèle (`BookingNotifications`, `FinanceNotifications`, `FleetNotifications`) ; restent ici ceux des
 * domaines pas encore rangés.
 *
 * ## La règle, telle qu'elle a été arrêtée le 2026-09-21
 *
 * | Événement                        | Destinataire                       |
 * |----------------------------------|------------------------------------|
 * | Réservations, inscriptions       | voir `BookingNotifications`        |
 * | Demande de pause déposée         | les administrateurs                |
 * | Pause validée / refusée          | l'agent concerné                   |
 * | Début d'agent prévu et dépassé   | les administrateurs, chaque matin  |
 * | Véhicules (pauses, immobilisation, préparation, service, fin) | voir `FleetNotifications` |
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

    // ----- Début d'agent provisoire -----------------------------------------

    /** La date prévue est passée sans début effectif : les administrateurs confirment ou reportent (2026-12-09). */
    public function provisionalStartOverdue(DriverContract $contract): void
    {
        $plate = $contract->vehicle?->vehicle_number ?? '';

        $this->channel->versLesAdmins(
            'Début d\'agent à confirmer',
            "{$plate} : arrivée de ".$this->channel->nomDe($contract->driver?->user).' prévue le '.$this->channel->jour($contract->start_date).' — à confirmer ou à reporter.',
            'warning',
            "/admin/driver-contracts/{$contract->id}",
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
