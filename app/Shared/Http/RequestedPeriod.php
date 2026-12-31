<?php

namespace App\Shared\Http;

use App\Shared\Support\BeninDate;
use App\Shared\Support\Period;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * La période demandée par `from` et `to`, telle qu'elle sera réellement lue.
 *
 * Sans `from`, elle part du premier jour d'activité ; sans `to`, elle finit aujourd'hui. Une date
 * dans le futur est ramenée à aujourd'hui plutôt que refusée : l'horloge d'un appareil en avance
 * ne doit pas vider l'écran.
 */
final class RequestedPeriod
{
    /** Dix ans, bornes comprises. */
    private const MAX_DAYS = 3653;

    /** @param  \Closure(): string  $firstDay  lu seulement quand `from` manque */
    public static function from(Request $request, \Closure $firstDay): Period
    {
        $data = Validator::make($request->query(), [
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d'],
        ], [
            'from.*' => 'Choisissez le premier jour.',
            'to.*' => 'Choisissez le dernier jour.',
        ])->validate();

        if (isset($data['from'], $data['to']) && $data['from'] > $data['to']) {
            throw ValidationException::withMessages(['to' => 'Le dernier jour doit suivre le premier.']);
        }
        $to = min($data['to'] ?? BeninDate::today(), BeninDate::today());
        $period = new Period(min($data['from'] ?? $firstDay(), $to), $to);

        if ($period->length() > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choisissez une période de dix ans au plus.']);
        }

        return $period;
    }

    /** La période à comparer, `previous_from` et `previous_to` : les deux, ou aucune. */
    public static function previous(Request $request): ?Period
    {
        $data = Validator::make($request->query(), [
            'previous_from' => ['nullable', 'required_with:previous_to', 'string', 'date_format:Y-m-d'],
            'previous_to' => ['nullable', 'required_with:previous_from', 'string', 'date_format:Y-m-d', 'after_or_equal:previous_from'],
        ], [
            'previous_from.*' => 'Choisissez le premier jour de la période d\'avant.',
            'previous_to.*' => 'Choisissez le dernier jour de la période d\'avant.',
        ])->validate();

        return isset($data['previous_from'], $data['previous_to']) ? new Period($data['previous_from'], $data['previous_to']) : null;
    }
}
