<?php

namespace App\Domains\Fleet\Domain\Rules;

use Carbon\CarbonImmutable;

/**
 * Les dix derniers jours ouvrés d'un véhicule, chacun avec ce qui s'y est passé.
 *
 * Un arrêt l'emporte sur tout, puis le paiement du jour. Un jour où le véhicule devait rouler et
 * qui n'a ni l'un ni l'autre est `missing` : la génération a manqué, il ne doit pas passer pour payé.
 */
final class RecentVehicleDays
{
    public const COUNT = 10;

    /** Quand un jour a plusieurs paiements (annulé puis refait), celui qui le résume. */
    private const PRIORITY = ['completed' => 'paid', 'pending' => 'pending', 'cancelled' => 'cancelled'];

    /**
     * @param  bool  $withToday  aujourd'hui a déjà quelque chose à montrer
     * @return list<string> jours ouvrés `Y-m-d`, du plus ancien au plus récent
     */
    public static function window(string $today, bool $withToday): array
    {
        $day = CarbonImmutable::parse($today);
        if (! $withToday) {
            $day = $day->subDay();
        }

        $days = [];
        for (; count($days) < self::COUNT; $day = $day->subDay()) {
            if (! $day->isWeekend()) {
                $days[] = $day->toDateString();
            }
        }

        return array_reverse($days);
    }

    /**
     * @param  ?string  $startedOn  premier jour où un agent a roulé sous ce contrat
     * @param  iterable<object{start: string, end: ?string, reason: string}>  $stops
     * @param  list<string>  $payments  statuts des paiements de contrat de ce jour
     * @return 'paid'|'pending'|'cancelled'|'paused'|'immobilized'|'not_started'|'missing'
     */
    public static function state(string $day, ?string $startedOn, iterable $stops, array $payments): string
    {
        foreach ($stops as $stop) {
            if ($stop->start <= $day && ($stop->end === null || $stop->end >= $day)) {
                return $stop->reason === 'agent_change' ? 'immobilized' : 'paused';
            }
        }
        if ($startedOn === null || $day < $startedOn) {
            return 'not_started';
        }
        foreach (self::PRIORITY as $status => $state) {
            if (in_array($status, $payments, true)) {
                return $state;
            }
        }

        return 'missing';
    }
}
