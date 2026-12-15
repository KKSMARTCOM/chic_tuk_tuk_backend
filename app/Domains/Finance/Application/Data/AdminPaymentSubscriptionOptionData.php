<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Un abonnement sur lequel l'admin peut enregistrer un versement de revenus. */
final class AdminPaymentSubscriptionOptionData extends BaseData
{
    public function __construct(
        public string $subscriptionBookingId,
        public string $bookingNumber,
        public ?string $clientName,
        public float $balanceDue,
    ) {}
}
