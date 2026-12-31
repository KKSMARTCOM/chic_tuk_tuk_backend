<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** Un agent, ou un propriétaire pour les versements. */
final class AdminFinanceLineData extends BaseData
{
    public function __construct(
        /** L'agent ou le propriétaire ; `null` si l'administrateur ne peut pas ouvrir sa fiche. */
        public ?string $id,
        public string $name,
        /** @var string[] numéros des véhicules concernés */
        public array $vehicles,
        /** Paiements en attente, ou courses terminées. */
        public ?int $count,
        /** En attente, payé sur la période, prix des courses ou reste à verser, selon le montant. */
        public float $amount,
        /** Commissions dues à ce jour. */
        public ?float $due = null,
        /** Le contrat à payer, quand le propriétaire n'en a qu'un. */
        public ?string $contractId = null,
    ) {}
}
