<?php

namespace App\Domains\Fleet\Application\Data;

use App\Shared\Data\BaseData;

/** Le contrat propriétaire d'un véhicule et son avancement. */
final class AdminDashboardVehicleContractData extends BaseData
{
    public function __construct(
        /** `null` sans la permission de voir les contrats. */
        public ?string $id,
        /** La durée prévue, en mois. */
        public int $months,
        /** Les mois travaillés, le même compte que la fiche de rémunération. */
        public int $workedMonths,
        /** Soldé : son agent roule encore jusqu'au bout de son propre contrat. */
        public bool $settled,
    ) {}
}
