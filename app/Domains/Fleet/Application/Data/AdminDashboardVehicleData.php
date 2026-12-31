<?php

namespace App\Domains\Fleet\Application\Data;

use App\Shared\Data\BaseData;
use App\Shared\Data\NamedLinkData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/** Un véhicule sur le tableau de bord de l'administration. */
final class AdminDashboardVehicleData extends BaseData
{
    public function __construct(
        public string $id,
        public string $vehicleNumber,
        /** En route, en pause, sans agent, en préparation, sans contrat. */
        #[LiteralTypeScriptType("'active' | 'paused' | 'immobilized' | 'pending' | 'none'")]
        public string $state,
        public ?NamedLinkData $driver,
        /** Début du contrat de l'agent (`Y-m-d`), ou date prévue si `driver_planned`. */
        public ?string $driverSince,
        /** L'agent est prévu, son début n'est pas encore confirmé. */
        public bool $driverPlanned,
        /** Conduit par un agent de l'agence, sans paiement journalier. */
        public bool $internal,
        public ?NamedLinkData $owner,
        /** @var AdminDashboardVehicleDayData[]|null `null` sans `view-payments`, en interne ou en préparation */
        public ?array $days,
        /** Paiements de contrat en attente ; `null` sans `view-payments`. */
        public ?float $pendingAmount,
        /** Jours ouvrés d'arrêt, aujourd'hui compris. */
        public ?int $stoppedDays,
        public ?AdminDashboardVehicleContractData $contract,
        public ?AdminDashboardPreparationData $preparation,
    ) {}
}
