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
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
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

    /**
     * La liste des fiches de rémunération.
     *
     * Une fiche par contrat propriétaire et par mois. Paginée et triée par l'API.
     *
     * `400 INVALID_LIST_QUERY` : un filtre ou un tri hors liste.
     */
    #[QueryParameter('filter[status]', 'Un statut : `draft` (brouillon), `validated`, `cancelled`.', type: 'string')]
    #[QueryParameter('filter[month]', 'Un mois, `AAAA-MM` ; une autre forme est ignorée.', type: 'string')]
    #[QueryParameter('filter[owner_id]', 'Les fiches des contrats de ce propriétaire.', type: 'string')]
    #[QueryParameter('sort', 'Un de `month`, `created_at` ; `-` devant pour l\'ordre décroissant. Par défaut `-month`.', type: 'string', default: '-month')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Fiches par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListRemunerationStatements $list): AdminRemunerationStatementPageData
    {
        return $this->guard($request, 'la liste des fiches de rémunération',
            'La liste des fiches de rémunération n\'a pas pu être chargée. Réessayez.', 'ADMIN_REMUNERATION_STATEMENTS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Le détail d'une fiche de rémunération.
     *
     * Un brouillon est recalculé à chaque lecture depuis les paiements ; une fiche validée rend ses
     * chiffres figés et ne se relit plus jamais depuis les paiements. `blocking` annonce ce qui
     * empêche la validation ; `siblings`, les fiches du même contrat, mois par mois.
     *
     * `404` : fiche introuvable.
     */
    public function show(Request $request, string $id): RemunerationStatementDetailData
    {
        return $this->guard($request, 'la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être chargée. Réessayez.', 'ADMIN_REMUNERATION_STATEMENT_FAILED',
            fn () => ($this->show)($id));
    }

    /**
     * Ajuster un brouillon.
     *
     * Prélèvements par ligne (`null` : la valeur proposée, la charge du mois), restes d'ouverture
     * (première fiche du contrat seulement), réparation, note, date d'établissement `issued_on`
     * (un jour du Bénin).
     *
     * `409 STATEMENT_NOT_DRAFT` : seul un brouillon se modifie ; une fiche validée s'annule.
     * `422` : prélever plus que le reste d'une ligne, solde dû négatif, retenue de réparation au-delà du reste ou des recettes.
     */
    public function update(Request $request, string $id, UpdateRemunerationStatementData $data, UpdateRemunerationStatement $update): RemunerationStatementDetailData
    {
        return $this->guard($request, 'l\'enregistrement de la fiche de rémunération',
            'Cette fiche de rémunération n\'a pas pu être enregistrée.', 'ADMIN_REMUNERATION_STATEMENT_UPDATE_FAILED',
            fn () => ($this->show)($update($this->show->find($id), $data)->id));
    }

    /**
     * Générer les brouillons d'un mois.
     *
     * Pour les contrats en cours pendant le mois — ni en attente, ni annulés, ni terminés avant le mois —, ou le
     * seul `vehicle_contract_id`. Un contrat qui a déjà sa fiche du
     * mois est sauté, comme tout mois avant la mise en service des fiches ; `created` compte les brouillons créés.
     */
    public function generate(Request $request, GenerateRemunerationStatementsData $data, GenerateRemunerationStatements $generate): StatementsGeneratedData
    {
        return $this->guard($request, 'la génération des fiches de rémunération',
            'Les brouillons n\'ont pas pu être générés. Réessayez.', 'ADMIN_REMUNERATION_GENERATE_FAILED',
            fn () => new StatementsGeneratedData($generate($data->month, $data->vehicleContractId)));
    }

    /**
     * Valider une fiche : la figer, la numéroter, rattacher ses paiements.
     *
     * Le PDF est produit ensuite, en file. Avec `send` (par défaut), le propriétaire est prévenu et
     * reçoit la fiche par e-mail ; `send: false` valide sans rien envoyer. `issued_on`, la date
     * d'établissement, est un jour du Bénin.
     *
     * `409 STATEMENT_NOT_DRAFT` : la fiche n'est plus un brouillon.
     * `409 STATEMENT_PREVIOUS_NOT_VALIDATED` : la fiche du mois précédent du même contrat doit être validée d'abord.
     * `409 STATEMENT_MONTH_NOT_OVER` : le mois n'est pas terminé.
     * `409 STATEMENT_AFTER_CONTRACT_END` : le mois est après la fin du contrat.
     * `409 STATEMENT_PAYMENTS_CHANGED` : des paiements ont changé pendant la validation ; recharger.
     * `409 STATEMENTS_HIDDEN_FROM_OWNERS` : fiches cachées aux propriétaires ; valider sans envoyer.
     * `422` : un écart entre recettes et paiements, ou un prélèvement refusé (voir `blocking`).
     */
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

    /**
     * Annuler une fiche validée, avec un motif.
     *
     * Elle garde son numéro et son PDF ; ses paiements sont détachés et un brouillon la remplace,
     * rendu par la réponse. Le propriétaire est prévenu si la fiche était à lui envoyer par e-mail.
     * Réservé à l'administrateur.
     *
     * `409 STATEMENT_NOT_VALIDATED` : seule une fiche validée s'annule.
     * `409 STATEMENT_LATER_VALIDATED` : une fiche plus récente du contrat est validée ; l'annuler d'abord.
     * `409 STATEMENT_ENDS_CONTRACT` : la fiche a soldé le contrat.
     */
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

    /**
     * Envoyer une fiche validée sans envoi, ou la renvoyer.
     *
     * Le PDF rangé repart par e-mail, avec une notification au propriétaire ; rien n'est recalculé.
     *
     * `409 STATEMENT_NOT_VALIDATED` : seule une fiche validée s'envoie.
     * `409 STATEMENT_PDF_EXPIRED` : le PDF a été effacé ; le régénérer d'abord.
     * `409 STATEMENTS_HIDDEN_FROM_OWNERS` : fiches cachées aux propriétaires.
     */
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

    /**
     * Vider les fiches annulées.
     *
     * Leurs numéros ne sont jamais réattribués. Réservé à l'administrateur.
     */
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
     * Le PDF d'une fiche.
     *
     * Un brouillon se rend à la volée, sans numéro ; une fiche validée rend son PDF rangé.
     * L'administration télécharge sans limite.
     *
     * `404` : fiche introuvable.
     * `410 STATEMENT_PDF_EXPIRED` : le PDF a été effacé au bout d'un an ; le régénérer.
     */
    #[FileResponse('application/pdf')]
    public function pdf(string $id, RenderRemunerationStatementPdf $render): Response
    {
        $file = $render($id);

        return response($file->bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.($file->number ?? 'brouillon').'.pdf"',
        ]);
    }

    /**
     * Reproduire le PDF d'une fiche validée depuis ses chiffres figés.
     *
     * Même numéro, même date ; le compteur de téléchargements du propriétaire ne bouge pas.
     *
     * `409 STATEMENT_NOT_VALIDATED` : seule une fiche validée a un PDF à reproduire.
     */
    public function regeneratePdf(Request $request, string $id, RegenerateRemunerationStatementPdf $regenerate): RemunerationStatementDetailData
    {
        return $this->guard($request, 'la régénération du PDF', 'Le PDF n\'a pas pu être régénéré.', 'ADMIN_REMUNERATION_PDF_REGENERATE_FAILED',
            function () use ($id, $regenerate) {
                $regenerate($id);

                return ($this->show)($id);
            });
    }
}
