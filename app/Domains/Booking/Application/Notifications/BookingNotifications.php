<?php

namespace App\Domains\Booking\Application\Notifications;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Application\NotificationChannel;
use App\Domains\Notification\Domain\Models\Notification;

/**
 * Qui est prévenu des réservations (2026-12). Sorti mot pour mot du `Notifier`, qui garde
 * les événements des domaines pas encore rangés ; `NotificationChannel` porte l'envoi.
 *
 * | Événement                        | Destinataire                       |
 * |----------------------------------|------------------------------------|
 * | Nouvelle réservation             | tous les agents, et les admins     |
 * | Course acceptée / démarrée /     | les administrateurs                |
 * | terminée / annulée / révoquée    |                                    |
 * | Course rouverte                  | l'agent de la course, lui seul     |
 * | Abonnement transféré             | le nouvel agent titulaire          |
 * | Inscription reçue                | les administrateurs                |
 *
 * ⚠️ Mêmes règles que le `Notifier` : APRÈS la transaction, jamais dedans, et sans
 * jamais échouer bruyamment.
 */
final class BookingNotifications
{
    public function __construct(private readonly NotificationChannel $channel) {}

    // ----- Réservations ------------------------------------------------------

    /**
     * Une réservation vient d'être créée.
     *
     * Deux publics, deux messages — et c'est voulu. Les AGENTS sont invités à la prendre
     * et repartent vers les courses disponibles ; les ADMINISTRATEURS sont informés
     * qu'elle est arrivée, et repartent vers son dossier. Un seul envoi commun aurait
     * renvoyé les administrateurs vers un écran d'agent que leur jeton refuse.
     *
     * ⚠️ Les administrateurs ont été ajoutés le 2026-09-22 : ils ne voyaient une nouvelle
     * réservation qu'en ouvrant l'application, alors que ce sont eux qui affectent les
     * courses qu'aucun agent ne prend.
     */
    public function bookingCreated(Booking $booking): void
    {
        $trajet = "Trajet : {$booking->from_location} → {$booking->to_location}";

        // `kind` et `booking_id` (2026-10-27) : la notification disparaît de la liste des
        // agents dès que la course n'est plus libre (`Notification::scopeVisible`).
        $this->channel->versLesAgents(
            'Nouvelle réservation disponible',
            $trajet,
            'info',
            '/driver/bookings/available',
            ['kind' => Notification::KIND_BOOKING_AVAILABLE, 'booking_id' => $booking->id],
        );

        $this->channel->versLesAdmins(
            'Nouvelle réservation',
            $booking->booking_number.' — '.$trajet,
            'info',
            "/admin/bookings/{$booking->id}",
        );
    }

    /**
     * La clôture d'une course a été annulée par l'administration.
     *
     * ⚠️ Prévient l'AGENT, et lui seul. Son gain lui a été retiré et sa commission
     * effacée : c'est sur son compte que cela change quelque chose. Les administrateurs
     * n'en sont pas informés pour la même raison qu'une pause validée ne leur revient
     * pas — c'est l'un d'eux qui vient d'agir.
     */
    public function bookingReopened(Booking $booking): void
    {
        $this->channel->vers(
            $booking->driver?->user,
            'Course rouverte',
            'La course '.$booking->booking_number.' a été rouverte : son gain et sa commission ont été annulés.',
            'warning',
            '/driver/bookings/assigned',
        );
    }

    /** Un agent a pris une course. */
    public function bookingAccepted(Booking $booking, User $agent): void
    {
        $this->channel->versLesAdmins(
            'Course acceptée',
            $this->channel->nomDe($agent).' a accepté la course '.$booking->booking_number,
            'success',
            "/admin/bookings/{$booking->id}",
        );
    }

    public function bookingStarted(Booking $booking, User $agent): void
    {
        $this->channel->versLesAdmins(
            'Course démarrée',
            $this->channel->nomDe($agent).' a démarré la course '.$booking->booking_number,
            'info',
        );
    }

    public function bookingCompleted(Booking $booking, User $agent): void
    {
        $this->channel->versLesAdmins(
            'Course terminée',
            $this->channel->nomDe($agent).' a terminé la course '.$booking->booking_number,
            'success',
        );
    }

    public function bookingCancelled(Booking $booking, User $agent, ?string $motif = null): void
    {
        $this->channel->versLesAdmins(
            'Course annulée par un agent',
            $this->channel->nomDe($agent).' a annulé la course '.$booking->booking_number
                .($motif ? " — motif : {$motif}" : ''),
            // `warning` et non `error` : une annulation est un fait de gestion prévu,
            // pas une panne. Réserver le rouge à ce qui exige une intervention.
            'warning',
        );
    }

    public function subscriptionRevoked(Booking $booking, User $agent): void
    {
        $this->channel->versLesAdmins(
            'Course d\'abonnement révoquée',
            $this->channel->nomDe($agent).' a révoqué la course '.$booking->booking_number
                .' : elle redevient disponible pour tous.',
            'warning',
        );
    }

    /**
     * Un administrateur a transféré un abonnement à un autre agent : le NOUVEAU titulaire
     * est prévenu, puisque des courses lui arrivent sans qu'il les ait demandées. Pas les
     * administrateurs : c'est l'un d'eux qui agit.
     */
    public function subscriptionTransferred(Booking $parent, User $newAgent): void
    {
        $this->channel->vers(
            $newAgent,
            'Abonnement transféré',
            "Vous êtes désormais titulaire de l'abonnement {$parent->booking_number} : "
                ."{$parent->from_location} → {$parent->to_location}",
            'info',
            '/driver/bookings/available',
        );
    }

    // ----- Inscriptions d'abonnement ----------------------------------------

    /** Une inscription d'abonnement est arrivée (2026-10-14) : les administrateurs. */
    public function enrollmentSubmitted(SubscriptionEnrollment $enrollment): void
    {
        $booking = $enrollment->booking;
        $this->channel->versLesAdmins(
            'Inscription reçue',
            "{$enrollment->client_name} a rempli l'inscription de l'abonnement {$booking?->booking_number}.",
            'info',
            $booking ? "/admin/bookings/{$booking->id}" : null,
        );
    }
}
