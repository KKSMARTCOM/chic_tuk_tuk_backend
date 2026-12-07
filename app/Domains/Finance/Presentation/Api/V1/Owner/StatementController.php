<?php

namespace App\Domains\Finance\Presentation\Api\V1\Owner;

use App\Domains\Finance\Application\Actions\DownloadOwnerStatementPdf;
use App\Domains\Finance\Application\Actions\ListOwnerVehicleStatements;
use App\Domains\Finance\Application\Data\OwnerStatementData;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les fiches de rémunération, côté propriétaire (2026-09-30).
 *
 * ⚠️ La portée passe par le VÉHICULE du propriétaire : la fiche d'autrui, comme un
 * brouillon ou une fiche annulée, est introuvable — 404, jamais 403, pour ne pas confirmer
 * au passant qu'elle existe.
 */
#[Group('Finance — Propriétaire')]
final class StatementController
{
    use GuardsInternalFailures;

    /**
     * Les fiches de rémunération validées d'un véhicule.
     *
     * Les fiches validées des contrats de ce véhicule, de la plus récente à la plus ancienne ; ni brouillon ni fiche
     * annulée.
     *
     * `404` : véhicule qui n'est pas le sien (jamais `403`), ou fiches pas encore ouvertes aux propriétaires.
     *
     * @return list<OwnerStatementData>
     */
    public function index(Request $request, string $id, ListOwnerVehicleStatements $list): array
    {
        return $this->guard($request, 'la liste des fiches de rémunération',
            'Les fiches de ce véhicule n\'ont pas pu être chargées. Réessayez.', 'OWNER_STATEMENTS_READ_FAILED',
            fn () => $list($request->user()->id, $id));
    }

    /**
     * Le PDF d'une fiche de rémunération.
     *
     * Un nombre limité de téléchargements par fiche (trois par défaut) ; au-delà, la fiche se
     * redemande à l'agence. La portée passe
     * par le véhicule du propriétaire.
     *
     * `404` : fiche d'autrui, brouillon, fiche annulée, ou fiches pas encore ouvertes aux propriétaires (jamais `403`).
     * `409 STATEMENT_NOT_READY` : le PDF est encore en préparation ; réessayer un peu plus tard.
     * `410 STATEMENT_PDF_EXPIRED` : le PDF a été effacé au bout d'un an.
     * `403 STATEMENT_DOWNLOAD_LIMIT` : la limite de téléchargements est atteinte.
     */
    #[FileResponse('application/pdf')]
    public function pdf(Request $request, string $id, DownloadOwnerStatementPdf $download): Response
    {
        return $this->guard($request, 'le PDF d\'une fiche de rémunération',
            'Votre fiche n\'a pas pu être téléchargée. Réessayez.', 'OWNER_STATEMENT_PDF_FAILED',
            function () use ($request, $id, $download) {
                $file = $download($request->user()->id, $id);

                return response($file->bytes, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'attachment; filename="fiche-de-remuneration-'.$file->number.'.pdf"',
                ]);
            });
    }
}
