<?php

namespace App\Domains\Finance\Application;

use App\Domains\Finance\Domain\Rules\StatementFigures;
use App\Shared\Pdf\BrandedPdf;
use Carbon\Carbon;

/**
 * Le PDF d'une fiche de rémunération, fidèle à la fiche manuelle d'origine.
 *
 * L'habillage vient de `BrandedPdf`. `html()` existe pour les tests : on vérifie le contenu sans décoder un PDF.
 *
 * Ni cachet ni signature depuis le 2026-10-05 : brouillon ou fiche validée, le bas de la
 * fiche ne porte que la date.
 */
final class RemunerationStatementPdf
{
    public function __construct(private readonly BrandedPdf $branded) {}

    public function html(StatementFigures $figures, ?string $number, bool $draft, ?Carbon $issuedOn): string
    {
        return view('pdf.remuneration-statement', [
            'f' => $figures,
            'number' => $number,
            'draft' => $draft,
            'issuedOn' => $issuedOn ?? Carbon::now(),
            'monthLabel' => mb_strtoupper(Carbon::parse($figures->month.'-01')->locale('fr')->translatedFormat('F Y')),
            ...$this->branded->viewData(),
        ])->render();
    }

    public function render(StatementFigures $figures, ?string $number, bool $draft, ?Carbon $issuedOn): string
    {
        return $this->branded->render($this->html($figures, $number, $draft, $issuedOn));
    }
}
