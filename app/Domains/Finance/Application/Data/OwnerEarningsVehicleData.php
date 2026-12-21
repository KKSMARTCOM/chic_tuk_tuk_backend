<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Un véhicule des gains du propriétaire ; l'ordre de la liste est celui des montants.
 *
 * Ses cumuls sont sa part des totaux : `collected` (paiements validés de la période),
 * `netValidated` (net des fiches validées des mois touchés), `disbursed` (versé sur la période)
 * et `outstanding` (reste à verser à ce jour, jamais négatif). Les trois derniers valent `null`
 * tant que les fiches ne sont pas ouvertes aux propriétaires.
 */
final class OwnerEarningsVehicleData extends BaseData
{
    public function __construct(
        public string $id,
        public string $vehicleNumber,
        public float $collected,
        public ?float $netValidated,
        public ?float $disbursed,
        public ?float $outstanding,
    ) {}
}
