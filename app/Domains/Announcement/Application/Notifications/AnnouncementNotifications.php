<?php

namespace App\Domains\Announcement\Application\Notifications;

use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Application\NotificationChannel;

/**
 * Qui est prévenu d'un communiqué (2026-12), sorti mot pour mot du `Notifier`.
 *
 * | Événement                        | Destinataire                          |
 * |----------------------------------|---------------------------------------|
 * | Communiqué envoyé / relancé      | ses destinataires (arrêtés à l'envoi) |
 *
 * ⚠️ Mêmes règles : APRÈS la transaction, jamais d'échec bruyant (le canal s'en charge).
 */
final class AnnouncementNotifications
{
    public function __construct(private readonly NotificationChannel $channel) {}

    /**
     * Un communiqué arrive chez l'un de ses destinataires (2026-10-13).
     *
     * ⚠️ Un appel PAR destinataire, depuis le job `DeliverAnnouncement` : la liste a été
     * arrêtée à l'envoi, et ce n'est pas à cette classe de la recalculer. `announcement_id`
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
