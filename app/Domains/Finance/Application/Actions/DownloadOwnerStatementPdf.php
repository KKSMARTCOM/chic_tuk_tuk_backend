<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Application\StatementPdfFile;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

/**
 * Le PDF d'une fiche, téléchargé par son propriétaire (2026-09-30).
 *
 * ⚠️ La portée passe par le VÉHICULE du propriétaire : la fiche d'autrui, comme un brouillon ou
 * une fiche annulée, est introuvable — 404, jamais 403, pour ne pas confirmer au passant qu'elle
 * existe. Interrupteur des fiches éteint : 404 aussi.
 */
final class DownloadOwnerStatementPdf
{
    public function __invoke(string $ownerId, string $statementId): StatementPdfFile
    {
        if (! RemunerationStatement::visibleToOwners()) {
            throw (new ModelNotFoundException)->setModel(RemunerationStatement::class);
        }
        $statement = RemunerationStatement::query()
            ->where('status', 'validated')
            ->whereHas('contract.vehicle', fn ($q) => $q->where('owner_id', $ownerId))
            ->findOrFail($statementId);

        // Effacé au bout d'un an : la fiche reste consultable, plus le fichier (2026-10-01).
        if ($statement->pdf_purged_at !== null) {
            throw new ApiException(410, 'STATEMENT_PDF_EXPIRED', 'Fichier indisponible.');
        }
        if ($statement->pdf_path === null || ! Storage::disk('local')->exists($statement->pdf_path)) {
            throw new ApiException(409, 'STATEMENT_NOT_READY', 'Votre fiche est en préparation. Réessayez dans quelques minutes.');
        }
        $bytes = Storage::disk('local')->get($statement->pdf_path);

        // Mise à jour CONDITIONNELLE : deux clics simultanés au 3e ne font pas un 4e.
        $counted = RemunerationStatement::query()->whereKey($statement->id)
            ->where('owner_download_count', '<', (int) config('remuneration.owner_download_limit'))
            ->increment('owner_download_count');
        if ($counted === 0) {
            // Une fiche reconstituée n'est jamais partie par e-mail : le propriétaire l'a reçue
            // sur papier (2026-10-01).
            throw new ApiException(403, 'STATEMENT_DOWNLOAD_LIMIT', $statement->delivery === 'none'
                ? 'Limite de téléchargement atteinte.'
                : 'Limite de téléchargement atteinte — la fiche vous a été envoyée par e-mail.');
        }

        return new StatementPdfFile($bytes, $statement->number);
    }
}
