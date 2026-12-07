<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\RemunerationStatementPdf;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\Storage;

/** Reproduire le PDF effacé depuis les chiffres figés : même numéro, même date (2026-10-01). */
final class RegenerateRemunerationStatementPdf
{
    public function __construct(
        private readonly ShowRemunerationStatement $show,
        private readonly PresentStatementFigures $present,
        private readonly RemunerationStatementPdf $pdf,
    ) {}

    public function __invoke(string $id): void
    {
        $statement = $this->show->find($id);
        if ($statement->status !== 'validated') {
            throw new ApiException(409, 'STATEMENT_NOT_VALIDATED', 'Seule une fiche validée a un PDF à régénérer.');
        }
        $path = sprintf('statements/%s/%s.pdf', $statement->month->format('Y'), $statement->number);
        Storage::disk('local')->put($path, $this->pdf->render(
            ($this->present)($statement), $statement->number, false, $statement->issued_on ?? $statement->validated_at,
        ));
        // Le compteur du propriétaire ne bouge pas : la régénération sert l'archive.
        $statement->update(['pdf_path' => $path, 'pdf_generated_at' => now(), 'pdf_purged_at' => null]);
    }
}
