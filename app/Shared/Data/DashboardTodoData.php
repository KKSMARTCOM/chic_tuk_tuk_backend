<?php

namespace App\Shared\Data;

use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un dossier « À traiter » du tableau de bord de l'administration, commun aux domaines.
 *
 * Le front compose la phrase et le lien ; ce qui ne sert pas à un dossier vaut `null`.
 */
final class DashboardTodoData extends BaseData
{
    /** L'ordre des types, à urgence égale. */
    public const TYPES = [
        'booking_unassigned', 'bookings_unassigned_more', 'vehicle_immobilized', 'payments_pending', 'statements_draft',
        'quote_awaiting', 'contract_to_settle', 'leave_requests', 'driver_start',
    ];

    public const URGENCIES = ['high', 'medium', 'normal'];

    public function __construct(
        #[LiteralTypeScriptType("'booking_unassigned' | 'bookings_unassigned_more' | 'vehicle_immobilized' | 'payments_pending' | 'statements_draft' | 'quote_awaiting' | 'contract_to_settle' | 'leave_requests' | 'driver_start'")]
        public string $type,
        #[LiteralTypeScriptType("'high' | 'medium' | 'normal'")]
        public string $urgency = 'normal',
        /** La réservation, le véhicule, le contrat propriétaire ou le contrat agent, selon `type`. */
        public ?string $targetId = null,
        /** Le client, le numéro du véhicule ou les agents, selon `type`. */
        public ?string $label = null,
        /** Heure murale d'un départ, ou date (`Y-m-d`) d'un début d'agent. */
        public ?string $at = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?int $count = null,
        public ?float $amount = null,
        /** Le mois des fiches (`Y-m`). */
        public ?string $month = null,
    ) {}
}
