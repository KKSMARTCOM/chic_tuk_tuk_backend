<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse d'une génération de fiches : combien de brouillons ont été créés. */
final class StatementsGeneratedData extends BaseData
{
    public function __construct(
        public int $created,
    ) {}
}
