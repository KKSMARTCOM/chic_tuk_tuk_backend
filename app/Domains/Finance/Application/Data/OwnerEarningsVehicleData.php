<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Un véhicule des gains du propriétaire ; l'ordre de la liste est celui des montants.
 *
 * Ses cumuls sont sa part des totaux : `collected` (paiements validés de la période),
 * `netValidated` (net des fiches validées des mois touchés), `netEstimate` (net estimé des mois
 * touchés encore sans fiche validée : le mois en cours et ceux en relecture), `disbursed` (versé
 * sur la période) et `outstanding` (reste à verser à ce jour, jamais négatif). Tous sauf
 * `collected` valent `null` tant que les fiches ne sont pas ouvertes aux propriétaires.
 */
final class OwnerEarningsVehicleData extends BaseData
{
    public function __construct(
        public string $id,
        public string $vehicleNumber,
        public float $collected,
        public ?float $netValidated,
        public ?float $netEstimate,
        public ?float $disbursed,
        public ?float $outstanding,
    ) {}
}
