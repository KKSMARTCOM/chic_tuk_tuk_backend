<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Models\Booking;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce qu'une réservation permet de faire d'elle, selon où elle en est.
 *
 * ## Pourquoi cette classe existe
 *
 * Le contrôleur Blade validait `status` par `in:pending,confirmed,in_progress,completed,
 * cancelled` et rien d'autre : n'IMPORTE quel statut pouvait donc suivre n'importe quel
 * autre. On pouvait remettre « En attente » une course terminée, ou reprendre une course
 * annulée. Signalé le 2026-09-22.
 *
 * Les trois règles d'action, elles, existaient bien — mais éparpillées en conditions de
 * gabarit (`$canAssign`, `$canRemoveDriver`, `$canDelete` en tête de `show.blade.php`),
 * donc invisibles de l'API et impossibles à tester. Un appel direct les contournait.
 *
 * Tout est réuni ici, et le serveur RÉPOND ce qu'il autorise : le front affiche ce qu'on
 * lui dit, il ne recalcule rien. Une seconde version de ces règles dans un `v-if`
 * divergerait au premier changement.
 */
final class BookingLifecycle
{
    /**
     * Les statuts qui CLÔTURENT une réservation. Rien n'en sort.
     *
     * ⚠️ C'est le point de la correction : une course terminée a produit une commission
     * et un gain d'agent, une course annulée a pu être recréée ailleurs, une course
     * expirée a raté son heure. Les rouvrir ne défait aucun de ces effets — cela crée
     * seulement une réservation dont l'historique ment.
     *
     * ⚠️ Le prix à payer : une clôture faite par erreur ne se rattrape plus depuis
     * l'écran. C'est délibéré — la seule issue honnête serait une action « annuler la
     * clôture » qui défasse la commission, pas un menu de statuts.
     */
    public const TERMINAL = ['completed', 'cancelled', 'expired', 'missed'];

    /**
     * Les transitions permises, depuis chaque statut.
     *
     * ⚠️ `confirmed → pending` n'y est PAS, alors que le Blade l'autorisait : il
     * laisserait une course « en attente » avec un agent encore affecté, deux
     * informations qui se contredisent. Le chemin de retour est « Retirer l'agent », qui
     * fait les deux d'un coup.
     */
    private const TRANSITIONS = [
        // L'accord du client passe par `AcceptQuoteByClient`, qui notifie les agents.
        'awaiting_client' => ['cancelled'],
        'pending' => ['confirmed', 'cancelled'],
        'confirmed' => ['in_progress', 'cancelled'],
        'in_progress' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        'expired' => [],
        'missed' => [],
    ];

    /** @return array<int, string> */
    public static function allowedStatusesFrom(string $status): array
    {
        return self::TRANSITIONS[$status] ?? [];
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, self::TERMINAL, true);
    }

    /**
     * Un agent peut-il être AFFECTÉ à cette course ?
     *
     * Repris de `$canAssign` dans `show.blade.php`, mot pour mot :
     *
     *  - la course n'a pas déjà d'agent ;
     *  - elle est `pending` — une course confirmée en a déjà un, une course close n'en a
     *    plus besoin ;
     *  - ⚠️ ce n'est PAS une course fille d'abonnement. Celles-là reviennent au TITULAIRE
     *    de l'abonnement ; leur affecter quelqu'un d'autre briserait la chaîne, et le
     *    prochain enfant créé par le cron repartirait quand même vers le titulaire.
     */
    public static function canAssignDriver(Booking $booking): bool
    {
        return ! $booking->driver_id
            && $booking->status === 'pending'
            && ! $booking->is_subscription_child;
    }

    /**
     * Les courses auxquelles un agent peut être affecté : `canAssignDriver()`, en requête.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public static function assignable(Builder $query): Builder
    {
        return $query->whereNull('driver_id')->where('status', 'pending')
            ->where(fn (Builder $q) => $q->whereNull('parent_booking_id')->orWhere('is_recurring', true)
                ->orWhereDoesntHave('parentBooking', fn (Builder $parent) => $parent->where('is_recurring', true)));
    }

    /**
     * L'agent peut-il être RETIRÉ ?
     *
     * Repris de `$canRemoveDriver` : il faut un agent, et une course qui n'est pas close.
     * Retirer l'agent d'une course terminée effacerait celui à qui la commission a été
     * versée.
     */
    public static function canRemoveDriver(Booking $booking): bool
    {
        return (bool) $booking->driver_id && ! self::isTerminal($booking->status);
    }

    /**
     * Les DÉTAILS de la course peuvent-ils être modifiés (trajet, horaires, prix) ?
     *
     * ⚠️ Repris de la garde qui entoure le lien « Modifier », identique sur la liste et
     * sur le dossier : `status === 'pending'`. Rien d'autre — y compris une course fille
     * d'abonnement, que le Blade laisse éditer tant qu'elle est en attente.
     *
     * ⚠️ Ce n'est PAS un chemin de changement de statut. `UpdateAdminBooking` n'accepte
     * jamais de champ `status` : le seul chemin qui en change est `ChangeBookingStatus`,
     * qui applique la matrice de transitions et notifie. Le contrôleur Blade, lui,
     * validait `status` dans le MÊME formulaire que l'édition du trajet — un
     * administrateur pouvait donc confirmer ou annuler une course sans jamais passer par
     * la logique déjà en place pour ce geste.
     */
    public static function canEdit(Booking $booking): bool
    {
        return in_array($booking->status, ['pending', 'awaiting_client'], true);
    }

    /**
     * La CLÔTURE peut-elle être annulée ?
     *
     * ⚠️ C'est la seule issue d'une course terminée, et elle ne passe pas par la matrice
     * de transitions : celle-ci ne décrit que des changements d'ÉTIQUETTE, alors que
     * rouvrir défait la commission, le gain de l'agent et son compteur de trajets. Une
     * clôture faite par erreur se rattrape donc, mais en défaisant, jamais en renommant.
     */
    public static function canReopen(Booking $booking): bool
    {
        return $booking->status === 'completed';
    }

    /**
     * La réservation peut-elle être SUPPRIMÉE ?
     *
     * ⚠️ Repris de `$canDelete` : seulement `cancelled` ou `expired`. Une course vivante
     * se termine ou s'annule ; une course terminée porte une ligne comptable que sa
     * suppression laisserait orpheline. La suppression n'est là que pour faire le ménage
     * de ce qui n'a pas eu lieu.
     */
    public static function canDelete(Booking $booking): bool
    {
        return in_array($booking->status, ['cancelled', 'expired'], true);
    }

    /**
     * Un DEVIS peut-il être généré (2026-12-28) ? Sur la réservation d'origine, dont le prix comprend
     * le retour et toutes les journées, et tant qu'elle n'est ni annulée ni expirée.
     */
    public static function canGenerateQuote(Booking $booking): bool
    {
        return ! $booking->parent_booking_id
            && ! in_array($booking->status, ['cancelled', 'expired'], true);
    }

    /**
     * L'abonnement a-t-il encore des courses à produire ?
     *
     * Repris de `$isActiveSubscription` dans `show.blade.php` (livré en production le
     * 2026-09-25) : un parent qui a encore des jours à générer, ou des trajets non traités
     * à rattraper. ⚠️ `remaining_days > 1` et non `> 0` : le jour en cours est compté, un
     * abonnement de N jours fait N journées (« Dernier jour » à 1).
     */
    public static function isRunningSubscription(Booking $booking): bool
    {
        return $booking->is_subscription_parent
            && ! in_array($booking->status, ['cancelled', 'expired'], true)
            && ($booking->remaining_days > 1
                || $booking->makeup_go_count > 0
                || $booking->makeup_return_count > 0);
    }

    /**
     * L'abonnement peut-il être TRANSFÉRÉ à un autre agent ?
     *
     * Repris de `$canTransfer` : un parent déjà pris, tant qu'il reste des courses à faire
     * — à générer, à rattraper, ou déjà générées et pas encore faites.
     */
    public static function canTransferSubscription(Booking $booking): bool
    {
        if (! $booking->is_subscription_parent || ! $booking->subscription_driver_id) {
            return false;
        }

        if (in_array($booking->status, ['cancelled', 'expired'], true)) {
            return false;
        }

        return self::isRunningSubscription($booking)
            || $booking->childBookings()->whereIn('status', ['pending', 'confirmed'])->exists();
    }

    /**
     * L'abonnement peut-il être RÉSILIÉ sans toucher au statut de son premier jour ?
     *
     * ⚠️ Le parent EST la course du premier jour. Quand celle-ci est faite (ou non
     * traitée), l'annuler — ce que faisait le Blade — la sortait du revenu d'abonnement
     * de l'agent, calculé sur les courses terminées. Tant qu'elle est en attente ou
     * acceptée, la résiliation reste le changement de statut ordinaire, qui annule tout.
     */
    public static function canTerminateSubscription(Booking $booking): bool
    {
        return self::isRunningSubscription($booking)
            && in_array($booking->status, ['completed', 'missed'], true);
    }

    /**
     * L'abonnement peut-il être RENOUVELÉ (2026-12-18) ?
     *
     * Un abonnement principal achevé : son premier jour est traité (fait ou non traité), il ne
     * reste rien à générer ni à rattraper, aucune course fille n'attend, et il n'a pas déjà été
     * renouvelé. Résilié compris ; annulé ou expiré, non.
     */
    public static function canRenewSubscription(Booking $booking): bool
    {
        return $booking->is_subscription_parent
            && in_array($booking->status, ['completed', 'missed'], true)
            && ! self::isRunningSubscription($booking)
            && ! self::hasOpenDays($booking)
            && ! ($booking->relationLoaded('renewal') ? $booking->renewal !== null : $booking->renewal()->exists());
    }

    /** Une journée de l'abonnement attend encore d'être faite. */
    private static function hasOpenDays(Booking $booking): bool
    {
        return array_key_exists('has_open_days', $booking->getAttributes())
            ? (bool) $booking->getAttribute('has_open_days')
            : $booking->childBookings()->whereIn('status', ['pending', 'confirmed'])->exists();
    }

    /**
     * De quoi charger d'avance les journées ouvertes d'une liste d'abonnements
     * (`withExists(BookingLifecycle::openDays())`), pour ne pas les demander ligne par ligne.
     *
     * @return array<string, \Closure>
     */
    public static function openDays(): array
    {
        return ['childBookings as has_open_days' => fn (Builder $day) => $day->whereIn('status', ['pending', 'confirmed'])];
    }
}
