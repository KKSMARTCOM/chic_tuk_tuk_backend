<?php

namespace App\Domains\Finance\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse d'une purge : combien de lignes annulées ont été supprimées. */
final class PurgedData extends BaseData
{
    public function __construct(
        public int $deleted,
    ) {}
}
