<?php

namespace App\Domains\Booking\Application\Data\Concerns;

use App\Domains\Booking\Domain\Rules\CirculationDays;
use Carbon\Carbon;
use Illuminate\Validation\Validator;

/**
 * Les jours de circulation d'une réservation en entrée (2026-12-17) : la liste
 * `circulation_days` (dimanche = 0 … samedi = 6), et encore l'ancien code `week_days` d'un
 * écran pas encore mis à jour. Si les deux arrivent, la liste l'emporte.
 *
 * Partagé par la réservation publique, la création et la modification par l'administration :
 * les trois recopiaient la même vérification du premier jour.
 */
trait ValidatesCirculationDays
{
    /** @return array<string, array<int, string>> */
    protected static function circulationDaysRules(): array
    {
        return [
            'circulation_days' => ['nullable', 'array', 'min:1', 'max:7'],
            // `numeric` d'abord : `integer` accepterait `true`, que `between` mesurerait en longueur.
            'circulation_days.*' => ['numeric', 'integer', 'between:0,6', 'distinct'],
        ];
    }

    /** @return array<string, string> */
    protected static function circulationDaysMessages(): array
    {
        return [
            'circulation_days.min' => 'Choisissez au moins un jour de circulation.',
            'circulation_days.*.between' => 'Un jour de circulation va de 0 (dimanche) à 6 (samedi).',
        ];
    }

    /**
     * Un abonnement (plusieurs jours) impose des jours de circulation, et son PREMIER jour
     * doit en être un — vérifié ici pour ressortir en 422 sur `pickup_date`, avec les jours à
     * choisir, au lieu de l'exception générique du calendrier.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function checkCirculationDays(Validator $validator, array $input): void
    {
        if ((int) ($input['days'] ?? 1) <= 1) {
            return;
        }

        $sent = $input['circulation_days'] ?? null;
        if (is_array($sent) && $sent === []) {
            return; // déjà refusée par `min:1`, avec son propre message
        }

        if (empty($sent) && empty($input['week_days'])) {
            $validator->errors()->add(
                'circulation_days',
                'Les jours de circulation sont requis pour une réservation sur plusieurs jours.',
            );

            return;
        }

        try {
            $days = CirculationDays::from(is_array($sent) ? $sent : ($input['week_days'] ?? null));
            $start = empty($input['pickup_date']) ? null : Carbon::parse($input['pickup_date']);
        } catch (\Throwable) {
            return; // liste ou date déjà signalées par les règles de base
        }

        if ($days && $start && ! $days->contains($start)) {
            $validator->errors()->add(
                'pickup_date',
                'La date de départ ne tombe pas un jour de circulation : choisissez un '.$days->names().'.',
            );
        }
    }

    /** La liste envoyée au service : celle reçue, sinon celle de l'ancien code. */
    protected function resolvedCirculationDays(): ?array
    {
        return CirculationDays::from($this->circulationDays ?: $this->weekDays?->value)?->days();
    }
}
