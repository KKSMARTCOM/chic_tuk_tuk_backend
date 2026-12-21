<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

/**
 * Un mois de la courbe des gains, un montant par véhicule dans l'ordre de `vehicles`. Le mois
 * d'avant la période (`lead`) ouvre la courbe et ne compte dans aucun cumul ; les autres sont
 * bornés à la période.
 */
final class OwnerEarningsMonthData extends BaseData
{
    public function __construct(
        /** `Y-m` */
        public string $month,
        public bool $lead,
        /** @var float[] les paiements validés */
        public array $collected,
        /**
         * Le solde dû des fiches validées, l'estimation du mois en cours ou d'un mois en
         * relecture ; `null` pour un véhicule sans chiffre ce mois-là (avant les fiches). `null`
         * en entier quand les fiches sont fermées aux propriétaires.
         *
         * @var list<float|null>|null
         */
        #[LiteralTypeScriptType('Array<number | null> | null')]
        public ?array $net,
        /** Au moins un net de ce mois est une estimation. */
        public bool $netEstimate,
        /** @var float[]|null les versements enregistrés, à leur date ; `null` fiches fermées */
        public ?array $disbursed,
    ) {}
}
