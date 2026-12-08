<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/**
 * Les totaux de la période. Charges, net, versé et dû valent `null` tant que les fiches ne
 * sont pas ouvertes aux propriétaires. Le dû (`outstanding`) est celui du jour, sur tous les
 * contrats : un versement n'est rattaché à aucun mois.
 */
final class OwnerEarningsTotalsData extends BaseData
{
    public function __construct(
        public float $collected,
        /** La même somme sur la période précédente de même longueur ; `null` si elle commence avant le premier contrat. */
        public ?float $collectedPrevious,
        public int $pendingCount,
        public float $pendingAmount,
        public ?float $chargesDeducted,
        public ?float $netValidated,
        public ?float $disbursed,
        public ?float $outstanding,
    ) {}
}
