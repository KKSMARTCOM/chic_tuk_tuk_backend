<?php

namespace App\Domains\Workforce\Application\Notifications;

use App\Domains\Notification\Application\NotificationChannel;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;

/**
 * Qui est prévenu des pauses des agents et des débuts d'agent (2026-12), sorti mot pour mot
 * du `Notifier`.
 *
 * | Événement                        | Destinataire                       |
 * |----------------------------------|------------------------------------|
 * | Demande de pause déposée         | les administrateurs                |
 * | Pause validée / refusée          | l'agent concerné                   |
 * | Début d'agent prévu et dépassé   | les administrateurs, chaque matin  |
 *
 * ⚠️ Mêmes règles : APRÈS la transaction, jamais d'échec bruyant (le canal s'en charge). Une
 * pause validée ne revient pas aux administrateurs : c'est l'un d'eux qui vient de la valider.
 */
final class WorkforceNotifications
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
}
