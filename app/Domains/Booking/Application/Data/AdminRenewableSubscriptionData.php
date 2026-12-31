<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** Un abonnement qui se termine ou vient de finir. */
final class AdminRenewableSubscriptionData extends BaseData
{
    public function __construct(
        public string $id,
        public string $bookingNumber,
        public ?string $client,
        /** Jours restants, celui en cours compris ; 0 une fois fini. */
        public int $remainingDays,
        /** Le dernier jour (`Y-m-d`), une fois fini. */
        public ?string $endedOn,
        /** L'abonnement est fini, et l'appelant peut le renouveler. */
        public bool $canRenew,
    ) {}
}
