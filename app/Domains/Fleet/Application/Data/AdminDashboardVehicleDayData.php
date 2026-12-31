<?php

namespace App\Domains\Fleet\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Un jour ouvré d'un véhicule. */
final class AdminDashboardVehicleDayData extends BaseData
{
    public function __construct(
        public string $date,
        /**
         * Paiement validé, en attente ou annulé, véhicule en pause ou immobilisé, aucun agent encore,
         * ou aucun paiement alors qu'il roulait.
         */
        #[LiteralTypeScriptType("'paid' | 'pending' | 'cancelled' | 'paused' | 'immobilized' | 'not_started' | 'missing'")]
        public string $state,
    ) {}
}
