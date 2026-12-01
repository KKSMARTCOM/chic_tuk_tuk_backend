<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Un paiement confirmé visible par l'agent concerné. */
final class DriverPaymentHistoryData extends BaseData
{
    public function __construct(
        public string $id,
        #[LiteralTypeScriptType("'commission' | 'subscription_revenue'")]
        public string $paymentType,
        public float $amount,
        public string $paymentDate,
        public string $paymentMethod,
        public ?string $subscriptionBookingNumber,
        public ?string $referenceNumber,
    ) {}
}
