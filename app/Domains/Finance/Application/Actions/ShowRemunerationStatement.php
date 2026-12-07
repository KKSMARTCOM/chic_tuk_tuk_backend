<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\Data\RemunerationStatementDetailData;
use App\Domains\Finance\Domain\Models\RemunerationStatement;

/** Le détail d'une fiche de rémunération, vu de l'administration. */
final class ShowRemunerationStatement
{
    public function __construct(
        private readonly BuildStatementFigures $build,
        private readonly ValidateRemunerationStatement $validate,
        private readonly PresentStatementFigures $present,
    ) {}

    public function __invoke(string $id): RemunerationStatementDetailData
    {
        return $this->detail($this->find($id));
    }

    /** La fiche, avec ce que son détail et le journal lisent. */
    public function find(string $id): RemunerationStatement
    {
        return RemunerationStatement::with(['contract.vehicle.owner', 'validator'])->findOrFail($id);
    }

    /** Figés pour une fiche validée ou annulée, recalculés pour un brouillon. */
    private function detail(RemunerationStatement $statement): RemunerationStatementDetailData
    {
        if ($statement->status !== 'draft') {
            return RemunerationStatementDetailData::fromStatement($statement, ($this->present)($statement), []);
        }

        $figures = ($this->build)($statement->contract, $statement->monthKey(), $statement);

        return RemunerationStatementDetailData::fromStatement($statement, $figures, $this->validate->blockers($statement, $figures));
    }
}
