<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Application\Data\Concerns\DescribesBookingKind;
use App\Domains\Booking\Application\Data\Concerns\MapsBookingSchedule;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Booking\Domain\Rules\PriceCalculator;
use App\Domains\Booking\Domain\Rules\UpcomingSubscriptionDays;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Enums\BookingStatus;
use App\Shared\Data\BaseData;
use Illuminate\Support\Facades\Storage;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;
use App\Domains\Booking\Domain\Enums\BookingKind;
use App\Domains\Booking\Domain\Enums\WeekDays;

/**
 * Le dossier complet d'une réservation — ex-Admin\BookingController::show().
 *
 * La vue Blade lit quarante champs du modèle ; ils sont repris ici, groupés par ce qu'ils
 * racontent : le trajet, l'argent, l'abonnement, l'agent.
 *
 * ⚠️ Les deux couples de montants ne disent PAS la même chose. `commission` et
 * `driverEarning` sont les montants RÉELS, écrits à la clôture de la course.
 * `commissionPreview` et `driverEarningPreview` en sont l'ESTIMATION, recalculée à chaque
 * lecture depuis le prix de base. Confondre les deux ferait annoncer un gain ACQUIS là où
 * il n'est qu'attendu.
 *
 * ⚠️ En base, `commission` et `driver_earning` sont NOT NULL et valent 0 par défaut : une
 * course non terminée y porte donc un zéro qui ressemble à un montant réglé. L'API les
 * rend `null` tant que la course n'est pas `completed`, pour que le front n'ait pas à
 * deviner si « 0 FCFA » veut dire « rien ne sera versé » ou « rien n'a encore été
 * calculé ». La décision se prend sur le STATUT et non sur la valeur : un zéro est une
 * valeur légitime.
 */
final class AdminBookingDetailData extends BaseData
{
    use DescribesBookingKind;
    use MapsBookingSchedule;

    public function __construct(
        public string $id,
        public string $bookingNumber,
        #[TypeScriptType(BookingStatus::class)]
        public string $status,
        /** `single` | `subscription_parent` | `subscription_child` | `simple_return`. */
        #[TypeScriptType(BookingKind::class)]
        public string $kind,
        public string $kindLabel,

        // ----- Le client -----------------------------------------------------
        public ?string $clientName,
        public ?string $phone,
        /** Le compte client, quand la course vient du site et non de l'administration. */
        public ?string $userName,
        public ?string $userEmail,

        // ----- Le trajet -----------------------------------------------------
        public string $fromLocation,
        public string $toLocation,
        /**
         * Coordonnées du trajet — absentes de `AdminBookingListItemData`, où rien n'en a
         * besoin. Le formulaire d'ÉDITION, lui, doit pouvoir présélectionner le trajet dans
         * l'autocomplétion sans obliger l'administrateur à le ressaisir : sans elles, tout
         * enregistrement qui ne touche pas au lieu enverrait des coordonnées à zéro et
         * effacerait le trajet existant.
         */
        public ?float $fromLat,
        public ?float $fromLng,
        public ?float $toLat,
        public ?float $toLng,
        /** Kilomètres, tels que le service de tarification les a calculés. */
        public ?float $distance,
        /** Heure MURALE, sans décalage — voir la règle du projet sur `pickup_at`. */
        public string $pickupAt,
        /** Heure murale elle aussi, `HH:MM`, renseignée sur un aller-retour. */
        public ?string $returnTime,
        public bool $roundTrip,
        public bool $isReturn,
        public int $days,
        public int $passengers,
        #[TypeScriptType('?'.WeekDays::class)]
        public ?string $weekDays,
        /** Les jours de circulation, dimanche = 0 … samedi = 6, rangés du lundi au dimanche. */
        #[LiteralTypeScriptType('number[] | null')]
        public ?array $circulationDays,
        /** « Lun → Ven (5j/7) » pour un raccourci, sinon « Lun, Mar, Jeu, Ven (4j/7) ». */
        public ?string $circulationDaysLabel,
        public ?string $specialRequests,
        public ?string $touristCircuitName,

        // ----- L'argent ------------------------------------------------------
        public float $basePrice,
        /** Le prix sans la majoration de l'heure de départ : ce qu'attend le formulaire de modification. */
        public int $rawPrice,
        public float $totalPrice,
        public float $discount,
        public ?string $promoCode,
        /** Commission RÉELLE, écrite à la clôture. Null tant que la course n'est pas terminée. */
        public ?float $commission,
        /** Gain RÉEL de l'agent. Null lui aussi tant que la course n'est pas terminée. */
        public ?float $driverEarning,
        /** Estimation recalculée à la lecture, pour une course pas encore terminée. */
        public float $commissionPreview,
        public float $driverEarningPreview,

        // ----- L'agent -------------------------------------------------------
        public ?string $driverId,
        public ?string $driverName,
        public ?string $driverPhone,
        /** L'agent titulaire d'un abonnement, qui n'est pas celui d'une course donnée. */
        public ?string $subscriptionDriverName,
        /** Son identifiant d'AGENT : le transfert l'exclut de la liste des candidats. */
        public ?string $subscriptionDriverId,

        // ----- L'abonnement --------------------------------------------------
        public bool $isRecurring,
        public ?string $parentBookingId,
        public ?string $parentBookingNumber,
        public int $remainingDays,
        public ?string $subscriptionEndDate,
        /** Les courses filles, pour un abonnement parent. */
        public int $childBookingsCount,
        /**
         * Les courses filles d'un abonnement parent, par date de prise en charge (vide
         * ailleurs). Le chargement doit inclure `childBookings.driver.user`.
         *
         * @var array<int, AdminBookingChildData>
         */
        public array $childBookings,
        /**
         * Les journées d'un abonnement parent pas encore générées, pour son calendrier (vide
         * ailleurs) : celles que la génération créera, rattrapages compris.
         *
         * @var array<int, UpcomingSubscriptionDayData>
         */
        public array $upcomingDays,
        public bool $isRevoked,
        public ?string $revokedAt,

        // ----- L'historique --------------------------------------------------
        public ?string $startedAt,
        public ?string $completedAt,
        public ?string $cancelledAt,
        public ?string $cancellationReason,
        public string $createdAt,
        public string $updatedAt,

        /**
         * L'acceptation des CGU (2026-09-29), et la version acceptée. Sur un retour ou un
         * jour d'abonnement, celle de la réservation d'origine. Nulles pour une course
         * saisie par l'administration : aucune case n'a été cochée.
         */
        public ?string $termsAcceptedAt,
        public ?string $termsVersion,

        /**
         * La course peut-elle encore être annulée ?
         *
         * Calculé par le serveur et jamais par le front : c'est `Booking::canBeCancelled()`,
         * une règle métier, et la recopier dans un `v-if` en ferait une seconde version à
         * maintenir.
         */
        public bool $canBeCancelled,

        /**
         * Ce que l'écran a le droit de proposer SUR CETTE course.
         *
         * ⚠️ Ces quatre champs sont la correction d'un défaut de conception du Blade :
         * ses règles d'action vivaient en conditions de gabarit (`$canAssign`,
         * `$canRemoveDriver`, `$canDelete` en tête de `show.blade.php`), donc invisibles
         * de l'API et contournables par un appel direct. Le serveur les APPLIQUE et les
         * ANNONCE : le front affiche ce qu'on lui dit, il ne recalcule rien.
         *
         * `allowedStatuses` est vide sur une course close — c'est ainsi que l'écran sait
         * qu'il n'y a plus rien à proposer, sans connaître la matrice de transitions.
         *
         * @var array<int, string>
         */
        #[TypeScriptType('array<'.BookingStatus::class.'>')]
        public array $allowedStatuses,
        public bool $canAssignDriver,
        public bool $canRemoveDriver,
        public bool $canDelete,
        /**
         * La clôture peut-elle être annulée ?
         *
         * ⚠️ C'est la SEULE issue d'une course terminée, et elle ne passe pas par le menu
         * des statuts : rouvrir défait la commission, le gain de l'agent et son compteur
         * de trajets, là où un changement de statut ne défait rien.
         */
        public bool $canReopen,
        /** Le bouton « Modifier » — uniquement une réservation EN ATTENTE. */
        public bool $canEdit,
        /**
         * Les deux gestes d'abonnement livrés en production par le Blade le 2026-09-25
         * et reportés le 2026-09-27 : voir `BookingLifecycle::canTransferSubscription()`
         * et `canTerminateSubscription()`.
         */
        public bool $canTransferSubscription,
        public bool $canTerminateSubscription,
        /** L'inscription d'un abonnement (2026-10-14) ; nulle hors parent d'abonnement. */
        public ?AdminEnrollmentData $enrollment = null,
        /** Le renouvellement (2026-12-18) : `BookingLifecycle::canRenewSubscription()`. */
        public bool $canRenew = false,
        /** L'abonnement que celui-ci reconduit. */
        public ?string $renewedFromId = null,
        public ?string $renewedFromNumber = null,
        /** L'abonnement qui reconduit celui-ci. */
        public ?string $renewalId = null,
        public ?string $renewalNumber = null,
        /** Le devis (2026-12-28) : `none` jamais généré, `ready` à télécharger, `expired` effacé du serveur. */
        #[LiteralTypeScriptType("'none' | 'ready' | 'expired'")]
        public string $quoteState = 'none',
        public ?string $quoteGeneratedAt = null,
        public bool $canGenerateQuote = false,
    ) {}

    public static function fromModel(Booking $booking): self
    {
        // Les montants réels n'existent qu'une fois la course terminée — voir le bloc
        // d'en-tête sur le zéro par défaut des deux colonnes.
        $settled = $booking->status === 'completed';

        // Le renouvellement : cherché pour un abonnement principal seulement, et chargé AVANT la
        // règle, qui le relit alors sans requête de plus.
        $renewal = $booking->is_subscription_parent ? $booking->renewal : null;
        $renewedFrom = $booking->renewed_from_id ? $booking->renewedFrom : null;

        return new self(
            id: $booking->id,
            bookingNumber: $booking->booking_number,
            status: $booking->status,
            kind: self::kind($booking),
            kindLabel: self::kindLabel($booking),

            clientName: $booking->client_name ?? $booking->user?->name,
            phone: $booking->phone ?? $booking->user?->phone,
            userName: $booking->user?->name,
            userEmail: $booking->user?->email,

            fromLocation: $booking->from_location,
            toLocation: $booking->to_location,
            fromLat: $booking->from_lat !== null ? (float) $booking->from_lat : null,
            fromLng: $booking->from_lng !== null ? (float) $booking->from_lng : null,
            toLat: $booking->to_lat !== null ? (float) $booking->to_lat : null,
            toLng: $booking->to_lng !== null ? (float) $booking->to_lng : null,
            distance: $booking->distance !== null ? (float) $booking->distance : null,
            pickupAt: self::pickupAt($booking),
            returnTime: $booking->return_time ? substr((string) $booking->return_time, 0, 5) : null,
            roundTrip: (bool) $booking->round_trip,
            isReturn: $booking->trip_type === 'return',
            days: (int) ($booking->days ?? 1),
            passengers: (int) ($booking->passengers ?? 1),
            weekDays: $booking->week_days,
            circulationDays: $booking->storedCirculationDays(),
            circulationDaysLabel: $booking->storedCirculationDays() !== null ? $booking->circulation()->label() : null,
            specialRequests: $booking->special_requests,
            touristCircuitName: $booking->touristCircuit?->name,

            basePrice: (float) $booking->base_price,
            rawPrice: app(PriceCalculator::class)->removeTimeSurcharge((int) $booking->base_price, $booking->pickup_time),
            totalPrice: (float) $booking->total_price,
            discount: (float) ($booking->discount ?? 0),
            promoCode: $booking->promoCode?->code,
            commission: $settled ? (float) $booking->commission : null,
            driverEarning: $settled ? (float) $booking->driver_earning : null,
            commissionPreview: (float) $booking->commission_preview,
            driverEarningPreview: (float) $booking->driver_earning_preview,

            driverId: $booking->driver_id,
            driverName: $booking->driver?->user?->name,
            driverPhone: $booking->driver?->user?->phone,
            subscriptionDriverName: $booking->subscriptionDriver?->user?->name,
            subscriptionDriverId: $booking->subscription_driver_id,

            isRecurring: (bool) $booking->is_recurring,
            parentBookingId: $booking->parent_booking_id,
            parentBookingNumber: $booking->parentBooking?->booking_number,
            remainingDays: (int) ($booking->remaining_days ?? 0),
            subscriptionEndDate: $booking->subscription_end_date?->format('Y-m-d'),
            childBookingsCount: $booking->childBookings->count(),
            childBookings: $booking->is_recurring
                ? $booking->childBookings
                    ->sortBy(fn (Booking $child) => self::pickupAt($child))
                    ->map(fn (Booking $child) => AdminBookingChildData::fromModel($child))
                    ->values()->all()
                : [],
            upcomingDays: array_map(
                fn (array $day) => new UpcomingSubscriptionDayData($day['date'], $day['number'], $day['is_makeup']),
                UpcomingSubscriptionDays::for($booking),
            ),
            isRevoked: (bool) $booking->is_revoked,
            revokedAt: self::instant($booking->revoked_at),

            startedAt: self::instant($booking->started_at),
            completedAt: self::instant($booking->completed_at),
            cancelledAt: self::instant($booking->cancelled_at),
            cancellationReason: $booking->cancellation_reason,
            createdAt: $booking->created_at->toIso8601String(),
            updatedAt: $booking->updated_at->toIso8601String(),

            termsAcceptedAt: self::instant(self::termsSource($booking)->terms_accepted_at),
            termsVersion: self::termsSource($booking)->terms_version,

            canBeCancelled: (bool) $booking->canBeCancelled(),

            allowedStatuses: BookingLifecycle::allowedStatusesFrom($booking->status),
            canAssignDriver: BookingLifecycle::canAssignDriver($booking),
            canRemoveDriver: BookingLifecycle::canRemoveDriver($booking),
            canDelete: BookingLifecycle::canDelete($booking),
            canReopen: BookingLifecycle::canReopen($booking),
            canEdit: BookingLifecycle::canEdit($booking),
            canTransferSubscription: BookingLifecycle::canTransferSubscription($booking),
            canTerminateSubscription: BookingLifecycle::canTerminateSubscription($booking),
            enrollment: $booking->is_recurring && $booking->enrollment ? AdminEnrollmentData::fromModel($booking->enrollment) : null,
            canRenew: BookingLifecycle::canRenewSubscription($booking),
            renewedFromId: $booking->renewed_from_id,
            renewedFromNumber: $renewedFrom?->booking_number,
            renewalId: $renewal?->id,
            renewalNumber: $renewal?->booking_number,
            quoteState: self::quoteState($booking),
            quoteGeneratedAt: self::instant($booking->quote_generated_at),
            canGenerateQuote: BookingLifecycle::canGenerateQuote($booking),
        );
    }

    private static function quoteState(Booking $booking): string
    {
        return match (true) {
            $booking->quote_generated_at === null => 'none',
            $booking->quote_path && Storage::disk('local')->exists($booking->quote_path) => 'ready',
            default => 'expired',
        };
    }

    /** Où lire l'acceptation des CGU : la réservation, sinon celle dont elle découle. */
    private static function termsSource(Booking $booking): Booking
    {
        return $booking->terms_accepted_at === null && $booking->parentBooking
            ? $booking->parentBooking
            : $booking;
    }
}
