<?php

namespace App\Domains\Finance\Presentation\Api\V1\Owner;

use App\Domains\Finance\Application\Actions\BuildOwnerEarnings;
use App\Domains\Finance\Application\Data\OwnerEarningsData;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Support\BeninDate;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Les gains du propriétaire sur une période, tous véhicules confondus : le tableau de bord.
 * La portée est le propriétaire connecté ; une période invalide est un 422.
 */
#[Group('Finance — Propriétaire')]
final class EarningsController
{
    use GuardsInternalFailures;

    /** Trois ans, bornes comprises. */
    private const MAX_DAYS = 1096;

    /**
     * Ce que rapportent tous ses tricycles sur une période.
     *
     * Seuls comptent les contrats du propriétaire, en cours ou soldés. `months` porte la courbe mois
     * par mois — paiements validés, net (estimé pour le mois en cours ou en relecture) et versé, un
     * montant par véhicule dans l'ordre de `vehicles` — et s'ouvre sur le mois d'avant la période
     * (`lead`) quand un contrat courait déjà : ce mois-là ne compte dans aucun cumul. Chaque véhicule porte ses cumuls : `collected`, `net_validated` (fiches
     * validées des mois touchés), `net_estimate` (estimation des mois touchés encore sans fiche
     * validée : le mois en cours et ceux en relecture), `disbursed` sur la période, et `outstanding`,
     * le reste à verser à ce jour, jamais négatif. Les totaux en sont la somme. Tout ce qui dépend des
     * fiches vaut `null` tant qu'elles ne sont pas ouvertes aux propriétaires.
     *
     * `422` : jour manquant ou mal écrit, période à l'envers, qui finit après aujourd'hui (jour du
     * Bénin) ou de plus de trois ans.
     */
    #[QueryParameter('from', 'Premier jour, `Y-m-d`.', required: true, type: 'string', example: '2026-10-01')]
    #[QueryParameter('to', 'Dernier jour, `Y-m-d`, au plus aujourd\'hui.', required: true, type: 'string', example: '2026-12-07')]
    public function show(Request $request, BuildOwnerEarnings $build): OwnerEarningsData
    {
        return $this->guard($request, 'la lecture des gains', 'Vos gains n\'ont pas pu être chargés. Réessayez.', 'OWNER_EARNINGS_READ_FAILED',
            function () use ($request, $build) {
                $data = Validator::make($request->query(), [
                    'from' => ['required', 'date_format:Y-m-d'],
                    'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.BeninDate::today()],
                ], [
                    'from.required' => 'Choisissez le premier jour.',
                    'from.date_format' => 'Choisissez le premier jour.',
                    'to.required' => 'Choisissez le dernier jour.',
                    'to.date_format' => 'Choisissez le dernier jour.',
                    'to.after_or_equal' => 'Le dernier jour doit suivre le premier.',
                    'to.before_or_equal' => 'La période ne peut pas finir après aujourd\'hui.',
                ])->validate();

                $days = CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) + 1;
                if ($days > self::MAX_DAYS) {
                    throw ValidationException::withMessages(['from' => 'Choisissez une période de trois ans au plus.']);
                }

                return $build($request->user()->id, $data['from'], $data['to']);
            });
    }
}
