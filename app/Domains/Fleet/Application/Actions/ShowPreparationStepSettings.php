<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Application\Data\PreparationStepSettingsData;
use App\Domains\Fleet\Application\Data\PreparationStepTemplateData;
use App\Domains\Fleet\Domain\Models\PreparationStepTemplate;

/** La liste par défaut des étapes de préparation (2026-10-20). */
final class ShowPreparationStepSettings
{
    public function __invoke(): PreparationStepSettingsData
    {
        return new PreparationStepSettingsData(
            steps: PreparationStepTemplate::query()->orderBy('position')->get()
                ->map(fn (PreparationStepTemplate $template) => PreparationStepTemplateData::fromModel($template))
                ->all(),
        );
    }
}
