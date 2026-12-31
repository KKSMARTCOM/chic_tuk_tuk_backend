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
 * Sans `from`, elle part du premier jour d'activité ; sans `to`, elle finit aujourd'hui. Une fin
 * dans le futur est ramenée à aujourd'hui plutôt que refusée : l'horloge d'un téléphone en avance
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

        $to = min($data['to'] ?? BeninDate::today(), BeninDate::today());
        $period = new Period($data['from'] ?? min($firstDay(), $to), $to);

        if ($period->from > $period->to) {
            throw ValidationException::withMessages(['to' => 'Le dernier jour doit suivre le premier.']);
        }
        if ($period->length() > self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choisissez une période de dix ans au plus.']);
        }

        return $period;
    }
}
