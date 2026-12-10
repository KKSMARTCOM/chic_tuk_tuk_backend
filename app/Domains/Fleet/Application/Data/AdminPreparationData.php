<?php

namespace App\Domains\Fleet\Application\Data;

use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Data\BaseData;

/** La réponse des écritures sur les étapes : la liste à jour et ce qu'on peut encore en faire. */
final class AdminPreparationData extends BaseData
{
    public function __construct(
        /** @var AdminPreparationStepData[] */
        public array $preparationSteps,
        public bool $preparationEditable,
    ) {}

    public static function forContract(VehicleContract $contract): self
    {
        $contract->refresh();
        $planned = $contract->provisionalDriverContract()->first()?->start_date?->toDateString();

        return new self(
            preparationSteps: $contract->preparationSteps()->with('doneBy')->get()
                ->map(fn ($step) => AdminPreparationStepData::fromModel($step, $planned))->all(),
            preparationEditable: PreparationSteps::isEditable($contract),
        );
    }
}
