<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Application\Data\Concerns\MapsBookingSchedule;
use App\Domains\Booking\Domain\Enums\BookingStatus;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;

/** Une course fille, dans la liste de la fiche d'un abonnement parent. */
final class AdminBookingChildData extends BaseData
{
    use MapsBookingSchedule;

    public function __construct(
        public string $id,
        public string $bookingNumber,
        /** Heure murale, comme `AdminBookingDetailData::$pickupAt`. */
        public string $pickupAt,
        #[TypeScriptType(BookingStatus::class)]
        public string $status,
        public ?string $driverName,
        /** Le sens du trajet : un aller et un retour peuvent tomber le même jour. */
        #[LiteralTypeScriptType("'go' | 'return'")]
        public string $tripType,
    ) {}

    public static function fromModel(Booking $booking): self
    {
        return new self(
            id: $booking->id,
            bookingNumber: $booking->booking_number,
            pickupAt: self::pickupAt($booking),
            status: $booking->status,
            driverName: $booking->driver?->user?->name,
            tripType: $booking->trip_type ?? 'go',
        );
    }
}
