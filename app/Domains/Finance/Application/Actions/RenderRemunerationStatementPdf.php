<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\RemunerationStatementPdf;
use App\Domains\Finance\Application\StatementPdfFile;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\Storage;

/**
 * Le PDF d'une fiche pour l'administration, jamais servi directement depuis le disque. Un
 * brouillon porte le filigrane « BROUILLON » ; une fiche validée sert le PDF rangé, ou le refait
 * depuis ses chiffres figés tant que la tâche en file ne l'a pas encore produit.
 */
final class RenderRemunerationStatementPdf
{
    public function __construct(
        private readonly ShowRemunerationStatement $show,
        private readonly BuildStatementFigures $build,
        private readonly PresentStatementFigures $present,
        private readonly RemunerationStatementPdf $pdf,
    ) {}

    public function __invoke(string $id): StatementPdfFile
    {
        $statement = $this->show->find($id);

        // Effacé au bout d'un an : l'admin le régénère, il n'est pas refait en silence.
        if ($statement->status !== 'draft' && $statement->pdf_purged_at !== null) {
            throw new ApiException(410, 'STATEMENT_PDF_EXPIRED', 'Fichier indisponible : le PDF a été effacé du serveur au bout d\'un an.');
        }

        $bytes = match (true) {
            $statement->status === 'draft' => $this->pdf->render(($this->build)($statement->contract, $statement->monthKey(), $statement), null, true, null),
            $statement->pdf_path !== null && Storage::disk('local')->exists($statement->pdf_path) => Storage::disk('local')->get($statement->pdf_path),
            default => $this->pdf->render(($this->present)($statement), $statement->number, false, $statement->issued_on ?? $statement->validated_at),
        };

        return new StatementPdfFile($bytes, $statement->number);
    }
}
