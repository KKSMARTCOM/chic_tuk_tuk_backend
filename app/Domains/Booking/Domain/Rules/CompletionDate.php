<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Shared\Support\BeninDate;

/**
 * Le jour, au Bénin, où une course s'est terminée. `completed_at` est enregistré en UTC : une
 * course finie à 0 h 30 au Bénin y porte encore la veille. Sans heure de fin (anciennes courses),
 * le jour de départ.
 */
final class CompletionDate
{
    /** L'expression SQL de ce jour, sur la table ou l'alias donné. */
    public static function sql(string $table = 'bookings'): string
    {
        return "COALESCE(({$table}.completed_at AT TIME ZONE 'UTC' AT TIME ZONE '".BeninDate::TIMEZONE."')::date, {$table}.pickup_date)";
    }
}
