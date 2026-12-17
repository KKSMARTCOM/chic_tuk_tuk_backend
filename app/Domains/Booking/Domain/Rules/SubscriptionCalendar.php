<?php

namespace App\Domains\Booking\Domain\Rules;

use Carbon\Carbon;

/**
 * Le calendrier d'un abonnement : jusqu'où courent ses jours, et quel est le prochain jour
 * de circulation. Les deux fonctions globales de l'ancien `app/Helpers/utils.php`,
 * déplacées mot pour mot le 2026-12-06.
 *
 * Depuis le 2026-12-17, elles lisent une liste de jours (`CirculationDays`) : un code
 * (`lun_ven`…) y est encore accepté et traduit. Rien, ou un code inconnu, valent « tous les
 * jours », comme avant.
 */
final class SubscriptionCalendar
{
    public static function endDate(string $startDate, int $days, CirculationDays|string|null $circulation): Carbon
    {
        $allowed = self::resolve($circulation);

        $current = Carbon::parse($startDate);
        $remaining = $days;

        // J1 compte si son jour est autorisé
        if (! $allowed->contains($current)) {
            throw new \Exception(
                'La date de départ choisie ne correspond pas aux jours de circulation sélectionnés.'
            );
        }

        // Compter les jours de circulation jusqu'à épuiser $days
        while ($remaining > 1) {
            $current->addDay();

            if ($allowed->contains($current)) {
                $remaining--;
            }
        }

        return $current; // date du dernier jour
    }

    public static function nextAllowedDay(Carbon $from, CirculationDays|string|null $circulation): ?Carbon
    {
        $allowed = self::resolve($circulation);

        $next = $from->copy()->addDay();

        // Avancer jusqu'au prochain jour autorisé (max 7 jours pour éviter boucle infinie)
        $attempts = 0;
        while (! $allowed->contains($next) && $attempts < 7) {
            $next->addDay();
            $attempts++;
        }

        return $attempts < 7 ? $next : null;
    }

    private static function resolve(CirculationDays|string|null $circulation): CirculationDays
    {
        if ($circulation instanceof CirculationDays) {
            return $circulation;
        }

        return CirculationDays::from($circulation) ?? CirculationDays::everyDay();
    }
}
