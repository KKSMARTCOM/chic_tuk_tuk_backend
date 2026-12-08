<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\ShowPreparationStepSettings;
use App\Domains\Fleet\Application\Actions\UpdatePreparationStepSettings;
use App\Domains\Fleet\Application\Data\PreparationStepSettingsData;
use App\Domains\Fleet\Application\Data\UpdatePreparationStepSettingsData;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;

/** La liste par défaut des étapes de préparation (2026-10-20), sous `manage-business-settings`. */
#[Group('Fleet — Admin')]
final class PreparationStepSettingsController
{
    use GuardsInternalFailures;

    /**
     * La liste par défaut des étapes de préparation, copiée sur chaque nouveau contrat en
     * attente.
     */
    public function show(Request $request, ShowPreparationStepSettings $show): PreparationStepSettingsData
    {
        return $this->guard($request, 'la lecture des étapes de préparation',
            'Les étapes de préparation n\'ont pas pu être chargées. Réessayez.', 'PREPARATION_SETTINGS_READ_FAILED',
            fn () => $show());
    }

    /**
     * Enregistre la liste par défaut des étapes de préparation.
     *
     * Le corps porte la liste COMPLÈTE, de 1 à 30 étapes, dans l'ordre : une étape absente est
     * retirée. Les contrats existants gardent leurs étapes.
     */
    public function update(
        Request $request,
        UpdatePreparationStepSettingsData $data,
        UpdatePreparationStepSettings $update,
        ShowPreparationStepSettings $show,
        FleetJournal $journal,
    ): PreparationStepSettingsData {
        return $this->guard($request, 'l\'enregistrement des étapes de préparation',
            'Les étapes de préparation n\'ont pas pu être enregistrées. Réessayez.', 'PREPARATION_SETTINGS_UPDATE_FAILED',
            function () use ($data, $update, $show, $journal) {
                $steps = fn ($settings) => collect($settings->steps)->map(fn ($s) => ['id' => $s->id, 'label' => $s->label])->all();
                $before = $steps($show());
                $after = $update($data);
                $journal->preparationStepsUpdated($before, $steps($after));

                return $after;
            });
    }
}
