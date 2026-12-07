<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Actions\CancelRemunerationStatement;
use App\Domains\Finance\Application\Actions\GenerateRemunerationStatements;
use App\Domains\Finance\Application\Actions\ListRemunerationStatements;
use App\Domains\Finance\Application\Actions\PurgeCancelledStatements;
use App\Domains\Finance\Application\Actions\RegenerateRemunerationStatementPdf;
use App\Domains\Finance\Application\Actions\RenderRemunerationStatementPdf;
use App\Domains\Finance\Application\Actions\SendRemunerationStatement;
use App\Domains\Finance\Application\Actions\ShowRemunerationStatement;
use App\Domains\Finance\Application\Actions\UpdateRemunerationStatement;
use App\Domains\Finance\Application\Actions\ValidateRemunerationStatement;
use App\Domains\Finance\Application\Data\AdminRemunerationStatementPageData;
use App\Domains\Finance\Application\Data\CancelRemunerationStatementData;
use App\Domains\Finance\Application\Data\GenerateRemunerationStatementsData;
use App\Domains\Finance\Application\Data\PurgedData;
use App\Domains\Finance\Application\Data\RemunerationStatementDetailData;
use App\Domains\Finance\Application\Data\StatementsGeneratedData;
use App\Domains\Finance\Application\Data\UpdateRemunerationStatementData;
use App\Domains\Finance\Application\Data\ValidateRemunerationStatementData;
use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Shared\Http\GuardsInternalFailures;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les fiches de rémunération, vues de l'administration (2026-09-30).
 *
 * Relire et ajuster se délègue ; valider, envoyer et annuler restent à l'administrateur —
 * les permissions sont posées sur les routes.
 */
#[Group('Finance — Admin')]
final class RemunerationStatementController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FinanceJournal`. */
    public function __construct(
        private readonly FinanceJournal $journal,
        private readonly ShowRemunerationStatement $show,
    ) {}

    public function index(Request $request, ListRemunerationStatements $list): AdminRemunerationStatementPageData
    {
        return $this->guard($request, 'la liste des fiches de rémunération',
            'La liste des fiches de rémunération n\'a pas pu être chargée. Réessayez.', 'ADMIN_REMUNERATION_STATEMENTS_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $id): RemunerationStatementDetailData
    {
        return $this->guard($request, 'la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être chargée. Réessayez.', 'ADMIN_REMUNERATION_STATEMENT_FAILED',
            fn () => ($this->show)($id));
    }

    public function update(Request $request, string $id, UpdateRemunerationStatementData $data, UpdateRemunerationStatement $update): RemunerationStatementDetailData
    {
        return $this->guard($request, 'l\'enregistrement de la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être enregistrée.', 'ADMIN_REMUNERATION_STATEMENT_UPDATE_FAILED',
            fn () => ($this->show)($update($this->show->find($id), $data)->id));
    }

    public function generate(Request $request, GenerateRemunerationStatementsData $data, GenerateRemunerationStatements $generate): StatementsGeneratedData
    {
        return $this->guard($request, 'la génération des fiches de rémunération',
            'Les brouillons n\'ont pas pu être générés. Réessayez.', 'ADMIN_REMUNERATION_GENERATE_FAILED',
            fn () => new StatementsGeneratedData($generate($data->month, $data->vehicleContractId)));
    }

    public function validateStatement(Request $request, string $id, ValidateRemunerationStatementData $data, ValidateRemunerationStatement $validate): RemunerationStatementDetailData
    {
        return $this->guard($request, 'la validation de la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être validée.', 'ADMIN_REMUNERATION_VALIDATE_FAILED',
            function () use ($request, $id, $data, $validate) {
                $statement = $validate($this->show->find($id), $request->user(), $data->issuedOn !== null ? Carbon::parse($data->issuedOn) : null, $data->send);
                $this->journal->remunerationStatementValidated($this->show->find($statement->id));

                return ($this->show)($statement->id);
            });
    }

    public function cancel(Request $request, string $id, CancelRemunerationStatementData $data, CancelRemunerationStatement $cancel): RemunerationStatementDetailData
    {
        return $this->guard($request, 'l\'annulation de la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être annulée.', 'ADMIN_REMUNERATION_CANCEL_FAILED',
            function () use ($request, $id, $data, $cancel) {
                $statement = $this->show->find($id);
                $replacement = $cancel($statement, $request->user(), $data->reason);
                $this->journal->remunerationStatementCancelled($statement->refresh(), $data->reason);

                return ($this->show)($replacement->id);
            });
    }

    /** Envoyer une fiche validée sans envoi, ou la renvoyer à la demande du propriétaire (2026-10-02). */
    public function send(Request $request, string $id, SendRemunerationStatement $send): RemunerationStatementDetailData
    {
        return $this->guard($request, 'l\'envoi de la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être envoyée.', 'ADMIN_REMUNERATION_SEND_FAILED',
            function () use ($id, $send) {
                $statement = $this->show->find($id);
                $resend = $statement->sent_at !== null;
                $send($statement);
                $this->journal->remunerationStatementSendRequested($statement, $resend);

                return ($this->show)($id);
            });
    }

    /** Vider les fiches annulées — `purge-remuneration-statements`, portée par la route (2026-10-01). */
    public function purgeCancelled(Request $request, PurgeCancelledStatements $purge): PurgedData
    {
        return $this->guard($request, 'la purge des fiches annulées',
            'Les fiches annulées n\'ont pas pu être vidées.', 'ADMIN_REMUNERATION_PURGE_FAILED',
            function () use ($purge) {
                $numbers = $purge();
                if ($numbers !== []) {
                    $this->journal->cancelledStatementsPurged($numbers);
                }

                return new PurgedData(count($numbers));
            });
    }

    /**
     * Le PDF de la fiche. Sans garde, comme avant le rangement : une panne y tombe sur le
     * rendu de dernier recours.
     */
    public function pdf(string $id, RenderRemunerationStatementPdf $render): Response
    {
        $file = $render($id);

        return response($file->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.($file->number ?? 'brouillon').'.pdf"',
        ]);
    }

    /** Reproduire le PDF effacé depuis les chiffres figés : même numéro, même date (2026-10-01). */
    public function regeneratePdf(Request $request, string $id, RegenerateRemunerationStatementPdf $regenerate): RemunerationStatementDetailData
    {
        return $this->guard($request, 'la régénération du PDF', 'Le PDF n\'a pas pu être régénéré.', 'ADMIN_REMUNERATION_PDF_REGENERATE_FAILED',
            function () use ($id, $regenerate) {
                $regenerate($id);

                return ($this->show)($id);
            });
    }
}
