<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** Les courses terminées d'une période, par quartier et par trajet. */
final class AdminTripsData extends BaseData
{
    public function __construct(
        public string $from,
        public string $to,
        /** Toutes les courses de la période : celles des trajets, et `off_map`. */
        public int $total,
        /** Les courses sans position, ou dont un bout est loin de tout quartier de la liste. */
        public int $offMap,
        /** @var TripPlaceData[] les plus fréquentés d'abord */
        public array $places,
        /** @var TripRouteData[] les plus suivis d'abord */
        public array $routes,
    ) {}
}
