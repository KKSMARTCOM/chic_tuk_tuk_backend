<?php

namespace App\Domains\Booking\Application\Data;

use App\Shared\Data\BaseData;

/** La réponse de `GET /public/places` (2026-10-27). */
final class PlaceSearchData extends BaseData
{
    public const ATTRIBUTION = '© contributeurs OpenStreetMap';

    public function __construct(
        /** @var PlaceSuggestionData[] */
        public array $places,
        public string $attribution = self::ATTRIBUTION,
    ) {}
}
