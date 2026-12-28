<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Models\Booking;

/**
 * Les lignes du devis d'une réservation, dans l'ordre où le client les lit (2026-12-28).
 *
 * Les prix sont ceux ENREGISTRÉS, majoration horaire et tarif négocié compris, jamais recalculés.
 * Le retour se déduit du total : sa course peut avoir été modifiée ou régénérée depuis. Ni
 * distance, ni commission, ni agent : le document part au client.
 */
final class QuoteLines
{
    /** @return list<array{label: string, value: string, strong: bool}> */
    public static function for(Booking $booking): array
    {
        $subscription = (bool) $booking->is_recurring;
        $roundTrip = (bool) $booking->round_trip;
        $days = max(1, (int) $booking->days);
        $go = (float) $booking->base_price;
        $perDay = (float) $booking->total_price / $days;
        $start = $booking->pickup_date->format('d/m/Y');
        $end = $booking->subscription_end_date?->format('d/m/Y');

        $lines = [
            'Type de réservation' => ($subscription ? 'Abonnement' : 'Course simple').($roundTrip ? ', aller-retour' : ''),
            'Départ' => $booking->from_location,
            'Arrivée' => $booking->to_location,
            'Date' => $subscription ? null : $start,
            'Période' => match (true) {
                ! $subscription => null,
                $end === null => "à partir du {$start}",
                default => "du {$start} au {$end}",
            },
            'Nombre de jours' => $subscription ? (string) $days : null,
            'Jours de circulation' => $subscription ? $booking->circulation()->shortNames() : null,
            'Heure de départ' => $booking->pickup_time_formatted,
            'Heure de retour' => $roundTrip && $booking->return_time ? substr((string) $booking->return_time, 0, 5) : null,
            // Une course simple sans retour n'a qu'un prix : le total suffit.
            'Prix du trajet' => $subscription && ! $roundTrip ? self::fcfa($go) : null,
            'Prix du trajet aller' => $roundTrip ? self::fcfa($go) : null,
            'Prix du trajet retour' => $roundTrip ? self::fcfa($perDay - $go) : null,
            'Prix par jour' => $subscription && $roundTrip ? self::fcfa($perDay) : null,
            'PRIX TOTAL' => self::fcfa((float) $booking->total_price),
            'Instructions' => $booking->special_requests,
        ];

        $result = [];
        foreach ($lines as $label => $value) {
            if (trim((string) $value) !== '') {
                $result[] = ['label' => $label, 'value' => (string) $value, 'strong' => $label === 'PRIX TOTAL'];
            }
        }

        return $result;
    }

    private static function fcfa(float $amount): string
    {
        return number_format($amount, 0, ',', ' ').' F CFA';
    }
}
