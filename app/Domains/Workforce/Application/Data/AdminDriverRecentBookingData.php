<?php

namespace App\Domains\Workforce\Application\Data;

use App\Domains\Booking\Application\Data\Concerns\MapsBookingSchedule;
use App\Domains\Booking\Domain\Models\Booking;
use App\Shared\Data\BaseData;
use App\Domains\Booking\Domain\Enums\BookingStatus;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;

/** Une ligne du cadre « Dernières courses » du dossier agent. */
final class AdminDriverRecentBookingData extends BaseData
{
    use MapsBookingSchedule;

    public function __construct(
        public string $id,
        #[TypeScriptType(BookingStatus::class)]
        public string $status,
        public string $fromLocation,
        public string $toLocation,
        public string $pickupAt,
        public float $driverEarning,
        public float $commission,
    ) {}

    public static function fromModel(Booking $booking): self
    {
        return new self(
            id: $booking->id,
            status: $booking->status,
            fromLocation: $booking->from_location,
            toLocation: $booking->to_location,
            pickupAt: self::pickupAt($booking),
            driverEarning: (float) $booking->driver_earning,
            commission: (float) $booking->commission,
        );
    }
}
