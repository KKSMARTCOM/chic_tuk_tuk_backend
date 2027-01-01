<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** POST /admin/payments/cancel-batch — un motif obligatoire, sans notification par défaut. */
final class CancelPaymentsBatchData extends BaseData
{
    public function __construct(
        /** @var string[] */
        public array $paymentIds,
        public string $reason,
        public bool $notifyDrivers = false,
        /** @var string[] Ceux que l'écran montrait en attente : validés depuis, ils sont refusés. */
        public array $pendingIds = [],
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'payment_ids' => ['required', 'array', 'min:1', 'max:500'],
            'payment_ids.*' => ['uuid'],
            'reason' => ['required', 'string', 'max:255'],
            'notify_drivers' => ['sometimes', 'boolean'],
            'pending_ids' => ['sometimes', 'array', 'max:500'],
            'pending_ids.*' => ['uuid'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'payment_ids.required' => 'Sélectionnez au moins un paiement.',
            'reason.required' => 'Le motif de l\'annulation est obligatoire.',
        ];
    }
}
