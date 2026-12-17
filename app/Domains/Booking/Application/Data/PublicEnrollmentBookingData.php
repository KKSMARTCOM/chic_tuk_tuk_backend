<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Domain\Enums\WeekDays;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;

final class PublicEnrollmentBookingData extends BaseData
{
    public function __construct(
        public string $bookingNumber,
        public string $fromLocation,
        public string $toLocation,
        public string $pickupDate,
        public string $pickupTime,
        public bool $roundTrip,
        public ?string $returnTime,
        #[TypeScriptType('?'.WeekDays::class)]
        public ?string $weekDays,
        /** Les jours de circulation, dimanche = 0 … samedi = 6, rangés du lundi au dimanche. */
        #[LiteralTypeScriptType('number[] | null')]
        public ?array $circulationDays,
        /** « Lun → Ven (5j/7) » pour un raccourci, sinon « Lun, Mar, Jeu, Ven (4j/7) ». */
        public ?string $circulationDaysLabel,
        public int $days,
        public ?string $specialRequests,
    ) {}

    public static function fromBooking(Booking $booking): self
    {
        return new self(
            bookingNumber: $booking->booking_number,
            fromLocation: $booking->from_location,
            toLocation: $booking->to_location,
            pickupDate: $booking->pickup_date->toDateString(),
            pickupTime: substr((string) $booking->pickup_time, 0, 5),
            roundTrip: (bool) $booking->round_trip,
            returnTime: $booking->return_time ? substr((string) $booking->return_time, 0, 5) : null,
            weekDays: $booking->week_days,
            circulationDays: $booking->storedCirculationDays(),
            circulationDaysLabel: $booking->storedCirculationDays() !== null ? $booking->circulation()->label() : null,
            days: (int) ($booking->days ?? 1),
            specialRequests: $booking->special_requests,
        );
    }
}
