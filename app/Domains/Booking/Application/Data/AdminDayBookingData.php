<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Domain\Enums\BookingStatus;
use App\Shared\Data\BaseData;
use App\Shared\Data\NamedLinkData;
use Spatie\TypeScriptTransformer\Attributes\TypeScriptType;

/** Un départ du jour, sur le tableau de bord de l'administration. */
final class AdminDayBookingData extends BaseData
{
    public function __construct(
        public string $id,
        public string $bookingNumber,
        /** Heure MURALE, sans décalage — voir la règle du projet sur `pickup_at`. */
        public string $pickupAt,
        public string $from,
        public string $to,
        public ?string $client,
        public ?NamedLinkData $driver,
        #[TypeScriptType(BookingStatus::class)]
        public string $status,
        /** Un abonnement, ou l'une de ses journées. */
        public bool $subscription,
        /** La course attend un agent, et l'appelant peut l'affecter. */
        public bool $canAssign,
    ) {}
}
