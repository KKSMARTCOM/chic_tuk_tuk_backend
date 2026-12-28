<?php

namespace App\Domains\Booking\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Booking\Domain\Enums\BookingStatus;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Models\PopularPlace;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use App\Domains\Workforce\Domain\Models\Driver;

/**
 * Les traces de Booking (2026-12) : réservations, inscriptions d'abonnement, lieux
 * populaires et tarifs des courses. Sorties mot pour mot de `ActivityJournal`, qui garde
 * la plomberie (`record()`, `changes()`).
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie ; une tâche
 * planifiée trace depuis son action, au nom du « Système ».
 */
final class BookingJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    // ----- Réservations ------------------------------------------------------------------

    /** Une réservation du tunnel public : son auteur est le client, sans compte. */
    public function bookingCreatedOnline(Booking $booking): void
    {
        $this->journal->record(
            ActivityEvent::BookingCreated,
            $booking,
            "a réservé en ligne la course {$booking->booking_number}",
            actor: trim(($booking->client_name ?: 'Un client').' (en ligne)'),
        );
    }

    public function enrollmentSubmitted(SubscriptionEnrollment $enrollment): void
    {
        $this->journal->record(ActivityEvent::BookingEnrollmentSubmitted, $enrollment->booking,
            "a rempli l'inscription de l'abonnement {$enrollment->booking?->booking_number}",
            actor: trim(($enrollment->client_name ?: 'Un client').' (en ligne)'));
    }

    /** @param  list<string>  $fields */
    public function enrollmentCorrected(SubscriptionEnrollment $enrollment, array $fields): void
    {
        $this->journal->record(ActivityEvent::BookingEnrollmentCorrected, $enrollment->booking,
            "a corrigé l'inscription de l'abonnement {$enrollment->booking?->booking_number}",
            ['fields' => $fields]);
    }

    public function enrollmentLinkRenewed(SubscriptionEnrollment $enrollment): void
    {
        $this->journal->record(ActivityEvent::BookingEnrollmentLinkRenewed, $enrollment->booking,
            "a renouvelé le lien d'inscription de l'abonnement {$enrollment->booking?->booking_number}");
    }

    public function enrollmentIdDocumentsPurged(int $count): void
    {
        $this->journal->record(ActivityEvent::BookingEnrollmentIdDocumentPurged, null, "a effacé {$count} pièce(s) d'identité d'abonnements terminés");
    }

    public function bookingCreated(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingCreated, $booking, "a créé la réservation {$booking->booking_number}");
    }

    public function bookingUpdated(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingUpdated, $booking, "a modifié la réservation {$booking->booking_number}");
    }

    /** Le numéro est passé à part : la réservation n'existe plus quand on l'écrit. */
    public function bookingDeleted(string $bookingId, string $bookingNumber): void
    {
        $this->journal->record(
            ActivityEvent::BookingDeleted,
            null,
            "a supprimé la réservation {$bookingNumber}",
            ['booking_id' => $bookingId, 'booking_number' => $bookingNumber],
        );
    }

    public function driverAssigned(Booking $booking, ?Driver $driver): void
    {
        $this->journal->record(
            ActivityEvent::BookingDriverAssigned,
            $booking,
            "a affecté {$this->driverName($driver)} à la course {$booking->booking_number}",
            ['driver_id' => $driver?->id],
        );
    }

    public function driverRemoved(Booking $booking, ?Driver $driver): void
    {
        $this->journal->record(
            ActivityEvent::BookingDriverRemoved,
            $booking,
            "a retiré {$this->driverName($driver)} de la course {$booking->booking_number}",
            ['driver_id' => $driver?->id],
        );
    }

    public function bookingStatusChanged(Booking $booking, string $from, string $to): void
    {
        $this->journal->record(
            ActivityEvent::BookingStatusChanged,
            $booking,
            "a passé la course {$booking->booking_number} de « {$this->statusLabel($from)} » à « {$this->statusLabel($to)} »",
            ['from' => $from, 'to' => $to],
        );
    }

    public function bookingReopened(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingReopened, $booking, "a rouvert la course terminée {$booking->booking_number}");
    }

    public function bookingAccepted(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingAccepted, $booking, "a accepté la course {$booking->booking_number}");
    }

    public function bookingStarted(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingStarted, $booking, "a démarré la course {$booking->booking_number}");
    }

    public function bookingCompleted(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingCompleted, $booking, "a terminé la course {$booking->booking_number}");
    }

    public function bookingCancelled(Booking $booking, ?string $reason): void
    {
        $this->journal->record(
            ActivityEvent::BookingCancelled,
            $booking,
            "a annulé la course {$booking->booking_number}".($reason ? " : « {$reason} »" : ''),
            ['reason' => $reason],
        );
    }

    /** Tâche planifiée : une réservation restée en attente 24 h après son heure. */
    public function bookingExpired(Booking $booking): void
    {
        $this->journal->record(
            ActivityEvent::BookingExpired,
            $booking,
            "a expiré la réservation {$booking->booking_number}, restée sans agent",
            actor: ActivityJournal::SYSTEM,
        );
    }

    public function subscriptionRevoked(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::SubscriptionRevoked, $booking, "a rendu la course d'abonnement {$booking->booking_number}");
    }

    public function subscriptionTransferred(Booking $booking, ?Driver $to): void
    {
        $this->journal->record(
            ActivityEvent::SubscriptionTransferred,
            $booking,
            "a transféré l'abonnement {$booking->booking_number} à {$this->driverName($to)}",
            ['driver_id' => $to?->id],
        );
    }

    public function subscriptionTerminated(Booking $booking, ?string $reason): void
    {
        $this->journal->record(
            ActivityEvent::SubscriptionTerminated,
            $booking,
            "a résilié l'abonnement {$booking->booking_number}".($reason ? " : « {$reason} »" : ''),
            ['reason' => $reason],
        );
    }

    /** Le sujet est le NOUVEL abonnement ; l'ancien se lit dans la phrase et les propriétés. */
    public function subscriptionRenewed(Booking $source, Booking $renewed): void
    {
        $this->journal->record(
            ActivityEvent::SubscriptionRenewed,
            $renewed,
            "a renouvelé l'abonnement {$source->booking_number} en {$renewed->booking_number}",
            ['renewed_from_id' => $source->id],
        );
    }

    public function clientAccepted(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingClientAccepted, $booking, "a noté l'accord du client pour la réservation {$booking->booking_number}");
    }

    public function quoteGenerated(Booking $booking): void
    {
        $this->journal->record(ActivityEvent::BookingQuoteGenerated, $booking, "a généré le devis de la réservation {$booking->booking_number}");
    }

    public function quotesPurged(int $count): void
    {
        $this->journal->record(ActivityEvent::BookingQuotesPurged, null, "a effacé {$count} devis de réservations terminées");
    }

    // ----- Les lieux populaires (2026-10-27) ------------------------------------------------

    public function popularPlaceAdded(PopularPlace $place): void
    {
        $this->journal->record(ActivityEvent::PopularPlaceAdded, $place, "a ajouté le lieu populaire « {$place->name} »");
    }

    /** @param  array<string, array{from: mixed, to: mixed}>  $changes  les seuls champs changés */
    public function popularPlaceUpdated(PopularPlace $place, array $changes): void
    {
        $this->journal->record(ActivityEvent::PopularPlaceUpdated, $place, "a modifié le lieu populaire « {$place->name} »", $changes ? ['changes' => $changes] : []);
    }

    public function popularPlaceRemoved(string $name): void
    {
        $this->journal->record(ActivityEvent::PopularPlaceRemoved, null, "a supprimé le lieu populaire « {$name} »");
    }

    // ----- Les réglages ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function pricingUpdated(array $before, array $after): void
    {
        $this->journal->record(ActivityEvent::PricingUpdated, null, 'a modifié les tarifs des courses', $this->journal->changes($before, $after));
    }

    /** Copiée : `ActivityJournal` s'en sert encore pour les contrats agents et les affectations. */
    private function driverName(?Driver $driver): string
    {
        return $driver?->user?->name ?? 'un agent';
    }

    private function statusLabel(string $status): string
    {
        return BookingStatus::tryFrom($status)?->label() ?? $status;
    }
}
