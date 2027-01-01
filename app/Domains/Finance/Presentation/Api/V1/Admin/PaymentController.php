<?php

namespace App\Domains\Finance\Presentation\Api\V1\Admin;

use App\Domains\Finance\Application\Journal\FinanceJournal;
use App\Domains\Finance\Application\Actions\CancelPayment;
use App\Domains\Finance\Application\Actions\CancelPaymentsBatch;
use App\Domains\Finance\Application\Actions\CorrectCollectionDate;
use App\Domains\Finance\Application\Actions\CreatePayment;
use App\Domains\Finance\Application\Actions\DeletePayment;
use App\Domains\Finance\Application\Actions\ListDriverSubscriptionPaymentOptions;
use App\Domains\Finance\Application\Actions\ListPayableDrivers;
use App\Domains\Finance\Application\Actions\ListPayments;
use App\Domains\Finance\Application\Actions\PurgeCancelledPayments;
use App\Domains\Finance\Application\Actions\ShowPaymentDetail;
use App\Domains\Finance\Application\Actions\UpdatePayment;
use App\Domains\Finance\Application\Actions\ValidatePayment;
use App\Domains\Finance\Application\Actions\ValidatePaymentsBatch;
use App\Domains\Finance\Application\Data\AdminPaymentDetailData;
use App\Domains\Finance\Application\Data\AdminPaymentDriverOptionData;
use App\Domains\Finance\Application\Data\AdminPaymentPageData;
use App\Domains\Finance\Application\Data\AdminPaymentSubscriptionOptionData;
use App\Domains\Finance\Application\Data\CancelPaymentsBatchData;
use App\Domains\Finance\Application\Data\CorrectCollectionDateData;
use App\Domains\Finance\Application\Data\CreatePaymentData;
use App\Domains\Finance\Application\Data\PaymentsCancelledData;
use App\Domains\Finance\Application\Data\PaymentsValidatedData;
use App\Domains\Finance\Application\Data\PurgeCancelledPaymentsData;
use App\Domains\Finance\Application\Data\PurgedData;
use App\Domains\Finance\Application\Data\UpdatePaymentData;
use App\Domains\Finance\Application\Data\ValidatePaymentData;
use App\Domains\Finance\Application\Data\ValidatePaymentsBatchData;
use App\Domains\Finance\Domain\Models\Payment;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Les paiements, vus de l'administration — ex-Admin\PaymentController (P2).
 *
 * Toutes les règles vivent dans les actions du domaine (ex-`PaymentService`) : plafonds,
 * états permis, notification de l'agent à la validation et à l'annulation. Les
 * écritures renvoient la fiche à jour.
 */
#[Group('Finance — Admin')]
final class PaymentController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `FinanceJournal`. */
    public function __construct(private readonly FinanceJournal $journal) {}

    /**
     * La liste des paiements.
     *
     * Paginée et triée par l'API. `counts` donne le nombre de paiements de chaque statut (`all` : tous
     * sauf les annulés) ; il suit la recherche et les autres filtres, jamais le statut choisi. `total`
     * porte sur tout ce qui est filtré, et `days` sur les jours de la page, entiers ; `days` est vide
     * quand la liste n'est pas triée par date.
     * Les cartes (`stats`) portent sur toute la table, quels que soient les filtres.
     * Les paiements annulés sont masqués tant que `filter[status]` n'est pas donné.
     * `payment_date` est un jour du Bénin, sans heure.
     *
     * `400 INVALID_LIST_QUERY` : un filtre ou un tri hors liste. `403 FORBIDDEN` : `filter[owner_id]`
     * sans la permission `view-owners`.
     */
    #[QueryParameter('filter[driver_id]', 'L\'agent (identifiant de l\'agent, pas de son compte).', type: 'string')]
    #[QueryParameter('filter[status]', 'Un statut : `pending`, `completed`, `cancelled`, `failed`. Sans lui, les annulés sont masqués.', type: 'string')]
    #[QueryParameter('filter[payment_type]', 'Un type : `commission`, `contract`, `subscription_revenue`.', type: 'string')]
    #[QueryParameter('filter[search]', 'Contenu dans le nom de l\'agent, le véhicule ou la référence, sans casse.', type: 'string')]
    #[QueryParameter('filter[date_from]', 'Paiements datés de ce jour ou après (`AAAA-MM-JJ`).', type: 'string')]
    #[QueryParameter('filter[date_to]', 'Paiements datés de ce jour ou avant (`AAAA-MM-JJ`).', type: 'string')]
    #[QueryParameter('filter[owner_id]', 'Les paiements de contrat qui reviennent à ce propriétaire, sans ceux qui reviennent à l\'agence. Demande aussi `view-owners`.', type: 'string')]
    #[QueryParameter('filter[anomaly]', 'Une anomalie à nettoyer : `no_month`, `no_contract`, `stopped_day`, `duplicate`, `pending_past`.', type: 'string')]
    #[QueryParameter('sort', 'Un de `amount`, `payment_date`, `created_at`, `driver_name` ; `-` devant pour l\'ordre décroissant. Par défaut `-payment_date`, puis `-created_at`.', type: 'string', default: '-payment_date')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Paiements par page, au plus 100.', type: 'int', default: 25)]
    #[QueryParameter('compact', '`1` : sans les cartes ni la liste des agents (`stats` nul, `drivers` vide), que donne `/admin/filter-options/drivers`.', type: 'string')]
    public function index(Request $request, ListPayments $list): AdminPaymentPageData
    {
        return $this->guard($request, 'la liste des paiements', 'La liste des paiements n\'a pas pu être chargée. Réessayez.', 'ADMIN_PAYMENTS_FAILED',
            fn () => $list($request->user(), $request->query()));
    }

    /**
     * Les agents à qui l'on peut saisir un paiement.
     *
     * Par défaut, les agents sous contrat agent actif. `type=contract` : tous ceux qui en ont eu un,
     * même terminé ; `type=subscription_revenue` : ceux à qui un revenu d'abonnement reste dû.
     *
     * @return list<AdminPaymentDriverOptionData>
     */
    #[QueryParameter('type', 'Le type de paiement à saisir : `contract` ou `subscription_revenue` ; absent, les agents sous contrat actif.', type: 'string')]
    public function payableDrivers(Request $request, ListPayableDrivers $list): array
    {
        return $this->guard($request, 'la liste des agents payables', 'Les agents n\'ont pas pu être chargés. Réessayez.', 'PAYABLE_DRIVERS_FAILED',
            fn () => $list($request->query('type')));
    }

    /**
     * Les abonnements d'un agent pour lesquels un revenu d'abonnement peut être saisi.
     *
     * @return list<AdminPaymentSubscriptionOptionData>
     */
    public function payableDriverSubscriptions(Request $request, string $driverId, ListDriverSubscriptionPaymentOptions $list): array
    {
        return $this->guard($request, 'les abonnements payables de l’agent', 'Les abonnements payables n\'ont pas pu être chargés. Réessayez.', 'PAYABLE_SUBSCRIPTIONS_FAILED',
            fn () => $list($driverId));
    }

    /**
     * La fiche d'un paiement.
     *
     * Avec la situation de l'agent : commissions dues et payées, paiements de son contrat agent en
     * cours (à défaut le dernier), revenu d'abonnement.
     *
     * `404` : paiement introuvable.
     */
    public function show(Request $request, string $paymentId, ShowPaymentDetail $show): AdminPaymentDetailData
    {
        return $this->guard($request, 'la fiche du paiement', 'Ce paiement n\'a pas pu être chargé. Réessayez.', 'ADMIN_PAYMENT_FAILED',
            fn () => $show($paymentId));
    }

    /**
     * Saisir un paiement.
     *
     * Il naît VALIDÉ, encaissé à sa date : il ne se modifie ni ne se supprime ensuite, il s'annule.
     * Aucune notification. Un paiement de contrat porte le contrat agent (`driver_contract_id`,
     * même terminé) et prend le mois de sa date. `payment_date` est un jour du Bénin, sans heure.
     *
     * `409 PAYMENT_EXCEEDS_BALANCE` : le montant dépasse ce qui reste dû (commission, solde du contrat).
     * `409 PAYMENT_WITHOUT_CONTRACT` : paiement de contrat sans contrat agent.
     * `409 SUBSCRIPTION_REQUIRED`, `409 SUBSCRIPTION_REVENUE_NOT_FOUND` : revenu d'abonnement sans abonnement valable.
     * `422` : date avant le début du contrat, contrat d'un autre agent, encaissement qu'une fiche déjà arrêtée aurait dû compter.
     */
    #[Created]
    public function store(Request $request, CreatePaymentData $data, ShowPaymentDetail $show, CreatePayment $create): AdminPaymentDetailData
    {
        return $this->guard($request, 'la création du paiement', 'Ce paiement n\'a pas pu être enregistré.', 'PAYMENT_CREATE_FAILED',
            function () use ($data, $show, $create) {
                $payment = $create($data->toServicePayload());
                $this->journal->paymentCreated($payment->load('driver.user'));

                return $show($payment->id)->created();
            });
    }

    /**
     * Modifier un paiement en attente.
     *
     * Ni le type, ni l'agent, ni le contrat, ni le statut ne changent.
     *
     * `409 PAYMENT_NOT_EDITABLE` : le paiement n'est plus en attente.
     * `409 PAYMENT_EXCEEDS_BALANCE` : le montant dépasse ce qui reste dû.
     * `409 PAYMENT_SUBSCRIPTION_IMMUTABLE` : l'abonnement d'un revenu d'abonnement ne change pas.
     */
    public function update(Request $request, string $paymentId, UpdatePaymentData $data, ShowPaymentDetail $show, UpdatePayment $updatePayment): AdminPaymentDetailData
    {
        return $this->guard($request, 'la modification du paiement', 'Ce paiement n\'a pas pu être modifié.', 'PAYMENT_UPDATE_FAILED',
            function () use ($paymentId, $data, $show, $updatePayment) {
                $updatePayment(Payment::findOrFail($paymentId), $data->toServicePayload());
                $this->journal->paymentUpdated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    /**
     * Valider un paiement en attente.
     *
     * L'agent est prévenu. `collected_on`, la date d'encaissement, est un jour du Bénin ; sans elle,
     * le paiement est encaissé aujourd'hui.
     *
     * `409 PAYMENT_NOT_PENDING` : le paiement n'est pas en attente.
     * `422` sur `collected_on` : date dans le futur, ou une fiche déjà arrêtée aurait dû compter cet encaissement.
     */
    public function validatePayment(Request $request, string $paymentId, ValidatePaymentData $data, ShowPaymentDetail $show, ValidatePayment $validate): AdminPaymentDetailData
    {
        return $this->guard($request, 'la validation du paiement', 'Ce paiement n\'a pas pu être validé.', 'PAYMENT_VALIDATE_FAILED',
            function () use ($paymentId, $data, $show, $validate) {
                $validate(Payment::findOrFail($paymentId), $data->collectedOn !== null ? Carbon::parse($data->collectedOn) : null);
                $this->journal->paymentValidated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    /**
     * Valider des paiements en groupe, à une même date d'encaissement.
     *
     * Silencieux, sauf `notify_drivers` : chaque agent est alors prévenu une fois par paiement.
     * Tout ou rien.
     *
     * `409 PAYMENT_NOT_PENDING` : l'un des paiements n'est pas en attente. `payment_ids` nomme ceux en cause.
     */
    public function validateBatch(Request $request, ValidatePaymentsBatchData $data, ValidatePaymentsBatch $validate): PaymentsValidatedData
    {
        return $this->guard($request, 'la validation groupée des paiements', 'Les paiements n\'ont pas pu être validés.', 'PAYMENTS_BATCH_VALIDATE_FAILED',
            function () use ($data, $validate) {
                $count = $validate($data->paymentIds, Carbon::parse($data->collectedOn), $data->notifyDrivers);
                $this->journal->paymentsValidatedInBatch($this->forJournal($data->paymentIds), $data->collectedOn);

                return new PaymentsValidatedData($count);
            });
    }

    /**
     * Annuler des paiements en groupe, avec un motif.
     *
     * Silencieux, sauf `notify_drivers`. Tout ou rien. `pending_ids` : ceux que l'écran montrait en
     * attente ; l'un d'eux validé entre-temps est refusé. Chaque refus nomme les siens dans `payment_ids`.
     *
     * `409 PAYMENT_NOT_FOUND` : l'un des paiements n'existe pas.
     * `409 PAYMENT_ALREADY_CANCELLED` : l'un d'eux est déjà annulé.
     * `409 PAYMENT_IN_VALIDATED_STATEMENT` : l'un d'eux est compté dans une fiche de rémunération validée.
     * `409 PAYMENT_STATUS_CHANGED` : l'un de `pending_ids` vient d'être validé.
     */
    public function cancelBatch(Request $request, CancelPaymentsBatchData $data, CancelPaymentsBatch $cancel): PaymentsCancelledData
    {
        return $this->guard($request, 'l\'annulation groupée des paiements', 'Les paiements n\'ont pas pu être annulés.', 'PAYMENTS_BATCH_CANCEL_FAILED',
            function () use ($data, $cancel) {
                $count = $cancel($data->paymentIds, $data->reason, $data->notifyDrivers, $data->pendingIds);
                $this->journal->paymentsCancelledInBatch($this->forJournal($data->paymentIds), $data->reason);

                return new PaymentsCancelledData($count);
            });
    }

    /**
     * Vider les paiements de contrat annulés.
     *
     * Tous, ou seulement `payment_ids`, tout ou rien. Réservé à l'administrateur.
     *
     * `409 PAYMENT_NOT_FOUND` : un paiement de la sélection n'existe pas.
     * `409 PAYMENT_NOT_CANCELLED` : un paiement de la sélection n'est pas annulé, ou est une commission.
     * Les deux nomment ceux en cause dans `payment_ids`.
     */
    public function purgeCancelled(Request $request, PurgeCancelledPaymentsData $data, PurgeCancelledPayments $purge): PurgedData
    {
        return $this->guard($request, 'la purge des paiements annulés', 'Les paiements annulés n\'ont pas pu être vidés.', 'PAYMENTS_PURGE_FAILED',
            function () use ($data, $purge) {
                ['count' => $count, 'total' => $total] = $purge($data->paymentIds);
                if ($count > 0) {
                    $this->journal->cancelledPaymentsPurged($count, $total);
                }

                return new PurgedData($count);
            });
    }

    /**
     * Corriger la date d'encaissement d'un paiement validé.
     *
     * `collected_on` est un jour du Bénin.
     *
     * `409 PAYMENT_NOT_COLLECTED` : le paiement n'est pas validé.
     * `409 PAYMENT_IN_VALIDATED_STATEMENT` : il est compté dans une fiche de rémunération validée.
     * `422` sur `collected_on` : date dans le futur, ou une fiche déjà arrêtée aurait dû compter cet encaissement.
     */
    public function correctCollectionDate(Request $request, string $paymentId, CorrectCollectionDateData $data, ShowPaymentDetail $show, CorrectCollectionDate $correct): AdminPaymentDetailData
    {
        return $this->guard($request, 'la correction de la date d\'encaissement', 'La date d\'encaissement n\'a pas pu être corrigée.', 'PAYMENT_COLLECTED_ON_FAILED',
            function () use ($paymentId, $data, $show, $correct) {
                $correct(Payment::findOrFail($paymentId), Carbon::parse($data->collectedOn));
                $this->journal->paymentUpdated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    /**
     * Annuler un paiement.
     *
     * L'agent est prévenu. Un paiement annulé ne compte plus comme payé.
     *
     * `409 PAYMENT_ALREADY_CANCELLED` : déjà annulé.
     * `409 PAYMENT_IN_VALIDATED_STATEMENT` : compté dans une fiche de rémunération validée ; annuler la fiche le libère.
     */
    public function cancel(Request $request, string $paymentId, ShowPaymentDetail $show, CancelPayment $cancelPayment): AdminPaymentDetailData
    {
        return $this->guard($request, 'l\'annulation du paiement', 'Ce paiement n\'a pas pu être annulé.', 'PAYMENT_CANCEL_FAILED',
            function () use ($paymentId, $show, $cancelPayment) {
                $cancelPayment(Payment::findOrFail($paymentId));
                $this->journal->paymentCancelled(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    /**
     * Supprimer un paiement en attente.
     *
     * `409 PAYMENT_NOT_DELETABLE` : seul un paiement en attente se supprime ; un paiement validé s'annule.
     */
    #[NoContent]
    public function destroy(Request $request, string $paymentId, DeletePayment $deletePayment): Response
    {
        return $this->guard($request, 'la suppression du paiement', 'Ce paiement n\'a pas pu être supprimé.', 'PAYMENT_DELETE_FAILED',
            function () use ($paymentId, $deletePayment) {
                $payment = Payment::with('driver.user')->findOrFail($paymentId);
                $label = $this->journal->paymentLabel($payment);
                $deletePayment($payment);
                $this->journal->paymentDeleted($payment->id, $label);

                return response()->noContent();
            });
    }

    /**
     * Les paiements d'un lot, dans l'ordre des jours, de quoi les nommer au journal.
     *
     * @param  list<string>  $paymentIds
     * @return Collection<int, Payment>
     */
    private function forJournal(array $paymentIds): Collection
    {
        return Payment::with('driver.user', 'vehicleContract.vehicle')
            ->whereIn('id', $paymentIds)
            ->orderBy('payment_date')
            ->get();
    }
}
