<?php

namespace App\Domains\Booking\Application\Data\Concerns;

/**
 * `days`, `round_trip` et `awaiting_client` ont une valeur par défaut : envoyés vides, ils la
 * prennent, comme s'ils étaient absents.
 */
trait DropsEmptyDefaults
{
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['days', 'round_trip', 'awaiting_client'] as $name) {
            if (array_key_exists($name, $properties) && $properties[$name] === null) {
                unset($properties[$name]);
            }
        }

        return $properties;
    }
}
