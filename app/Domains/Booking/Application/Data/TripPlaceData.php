<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** Un quartier, avec les courses qui en partent et celles qui y arrivent. */
final class TripPlaceData extends BaseData
{
    public function __construct(
        public string $name,
        public float $lat,
        public float $lng,
        public int $departures,
        public int $arrivals,
    ) {}
}
