<?php

namespace App\Domains\Workforce\Application\Data;

use App\Shared\Data\BaseData;
use App\Shared\Data\NamedLinkData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Un agent sur le tableau de bord de l'administration. Un montant vaut `null` sans sa permission. */
final class AdminDashboardDriverData extends BaseData
{
    public function __construct(
        public string $id,
        public string $name,
        /** Le véhicule qu'il conduit, ou qu'il conduira si `state` vaut `planned`. */
        public ?NamedLinkData $vehicle,
        /** Un contrat en cours, début confirmé ; faux pour un agent géré en interne. */
        public bool $underContract,
        /** Conduit pour l'agence, sans contrat ni paiement journalier. */
        public bool $internal,
        /** En course, en pause, disponible, début prévu, sans véhicule. */
        #[LiteralTypeScriptType("'on_trip' | 'paused' | 'available' | 'planned' | 'none'")]
        public string $state,
        /** Courses terminées sur la période. */
        public ?int $rides,
        public ?float $ridesAmount,
        /** Commissions encaissées sur la période. */
        public ?float $commissionsPaid,
        /** Commissions dues à ce jour, 0 pour un trop-payé. */
        public ?float $commissionsDue,
        /** Paiements de contrat en attente à ce jour. */
        public ?float $pendingPayments,
    ) {}
}
