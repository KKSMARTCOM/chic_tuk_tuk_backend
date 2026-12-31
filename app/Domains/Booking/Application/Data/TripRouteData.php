<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** Un trajet d'un quartier à un autre, et le nombre de courses qui l'ont suivi. */
final class TripRouteData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        public int $count,
    ) {}
}
