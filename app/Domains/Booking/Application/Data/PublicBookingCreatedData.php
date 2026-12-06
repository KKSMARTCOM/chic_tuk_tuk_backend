<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Domain\Enums\BookingStatus;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Data\BaseData;

/**
 * La réponse de `POST /public/bookings` : la confirmation, puis le message à afficher.
 *
 * Avant le 2026-12, `message` était posé par `additional()`, que la doc OpenAPI ne voit
 * pas. Mêmes champs que `BookingConfirmationData`, dans le même ordre, puis `message` :
 * le JSON garde ses clés dans l'ordre d'avant (`BookingResponseShapeTest`).
 */
final class PublicBookingCreatedData extends BaseData
{
    public function __construct(
        public string $bookingNumber,
        public BookingStatus $status,
        public string $statusLabel,
        public string $fromLocation,
        public string $toLocation,
        public string $pickupDate,
        public string $pickupTime,
        public bool $roundTrip,
        public ?string $returnTime,
        public bool $isRecurring,
        public int $days,
        public int $totalPrice,
        public ?string $enrollmentUrl,
        public string $message,
    ) {}

    public static function fromBooking(Booking $booking, string $message): self
    {
        $confirmation = BookingConfirmationData::fromModel($booking);

        return new self(
            bookingNumber: $confirmation->bookingNumber,
            status: $confirmation->status,
            statusLabel: $confirmation->statusLabel,
            fromLocation: $confirmation->fromLocation,
            toLocation: $confirmation->toLocation,
            pickupDate: $confirmation->pickupDate,
            pickupTime: $confirmation->pickupTime,
            roundTrip: $confirmation->roundTrip,
            returnTime: $confirmation->returnTime,
            isRecurring: $confirmation->isRecurring,
            days: $confirmation->days,
            totalPrice: $confirmation->totalPrice,
            enrollmentUrl: $confirmation->enrollmentUrl,
            message: $message,
        );
    }
}
