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

    public function index(Request $request, ListPayments $list): AdminPaymentPageData
    {
        return $this->guard($request, 'la liste des paiements', 'La liste des paiements n\'a pas pu être chargée. Réessayez.', 'ADMIN_PAYMENTS_FAILED',
            fn () => $list($request->query()));
    }

    /** @return list<AdminPaymentDriverOptionData> */
    public function payableDrivers(Request $request, ListPayableDrivers $list): array
    {
        return $this->guard($request, 'la liste des agents payables', 'Les agents n\'ont pas pu être chargés. Réessayez.', 'PAYABLE_DRIVERS_FAILED',
            fn () => $list($request->query('type')));
    }

    /** @return list<AdminPaymentSubscriptionOptionData> */
    public function payableDriverSubscriptions(Request $request, string $driverId, ListDriverSubscriptionPaymentOptions $list): array
    {
        return $this->guard($request, 'les abonnements payables de l’agent', 'Les abonnements payables n\'ont pas pu être chargés. Réessayez.', 'PAYABLE_SUBSCRIPTIONS_FAILED',
            fn () => $list($driverId));
    }

    public function show(Request $request, string $paymentId, ShowPaymentDetail $show): AdminPaymentDetailData
    {
        return $this->guard($request, 'la fiche du paiement', 'Ce paiement n\'a pas pu être chargé. Réessayez.', 'ADMIN_PAYMENT_FAILED',
            fn () => $show($paymentId));
    }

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

    public function update(Request $request, string $paymentId, UpdatePaymentData $data, ShowPaymentDetail $show, UpdatePayment $updatePayment): AdminPaymentDetailData
    {
        return $this->guard($request, 'la modification du paiement', 'Ce paiement n\'a pas pu être modifié.', 'PAYMENT_UPDATE_FAILED',
            function () use ($paymentId, $data, $show, $updatePayment) {
                $updatePayment(Payment::findOrFail($paymentId), $data->toServicePayload());
                $this->journal->paymentUpdated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    public function validatePayment(Request $request, string $paymentId, ValidatePaymentData $data, ShowPaymentDetail $show, ValidatePayment $validate): AdminPaymentDetailData
    {
        return $this->guard($request, 'la validation du paiement', 'Ce paiement n\'a pas pu être validé.', 'PAYMENT_VALIDATE_FAILED',
            function () use ($paymentId, $data, $show, $validate) {
                $validate(Payment::findOrFail($paymentId), $data->collectedOn !== null ? Carbon::parse($data->collectedOn) : null);
                $this->journal->paymentValidated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    /** Valider en groupe, à une date d'encaissement — silencieux par défaut (2026-10-01). */
    public function validateBatch(Request $request, ValidatePaymentsBatchData $data, ValidatePaymentsBatch $validate): PaymentsValidatedData
    {
        return $this->guard($request, 'la validation groupée des paiements', 'Les paiements n\'ont pas pu être validés.', 'PAYMENTS_BATCH_VALIDATE_FAILED',
            function () use ($data, $validate) {
                $count = $validate($data->paymentIds, Carbon::parse($data->collectedOn), $data->notifyDrivers);
                $this->journal->paymentsValidatedInBatch($this->forJournal($data->paymentIds), $data->collectedOn);

                return new PaymentsValidatedData($count);
            });
    }

    /** Annuler en groupe, avec un motif — silencieux par défaut (2026-10-01). */
    public function cancelBatch(Request $request, CancelPaymentsBatchData $data, CancelPaymentsBatch $cancel): PaymentsCancelledData
    {
        return $this->guard($request, 'l\'annulation groupée des paiements', 'Les paiements n\'ont pas pu être annulés.', 'PAYMENTS_BATCH_CANCEL_FAILED',
            function () use ($data, $cancel) {
                $count = $cancel($data->paymentIds, $data->reason, $data->notifyDrivers);
                $this->journal->paymentsCancelledInBatch($this->forJournal($data->paymentIds), $data->reason);

                return new PaymentsCancelledData($count);
            });
    }

    /**
     * Vider les paiements de contrat annulés — `purge-payments`, l'administrateur seul (2026-10-01) ;
     * tous, ou la sélection de la liste (2026-11-03).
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

    public function correctCollectionDate(Request $request, string $paymentId, CorrectCollectionDateData $data, ShowPaymentDetail $show, CorrectCollectionDate $correct): AdminPaymentDetailData
    {
        return $this->guard($request, 'la correction de la date d\'encaissement', 'La date d\'encaissement n\'a pas pu être corrigée.', 'PAYMENT_COLLECTED_ON_FAILED',
            function () use ($paymentId, $data, $show, $correct) {
                $correct(Payment::findOrFail($paymentId), Carbon::parse($data->collectedOn));
                $this->journal->paymentUpdated(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

    public function cancel(Request $request, string $paymentId, ShowPaymentDetail $show, CancelPayment $cancelPayment): AdminPaymentDetailData
    {
        return $this->guard($request, 'l\'annulation du paiement', 'Ce paiement n\'a pas pu être annulé.', 'PAYMENT_CANCEL_FAILED',
            function () use ($paymentId, $show, $cancelPayment) {
                $cancelPayment(Payment::findOrFail($paymentId));
                $this->journal->paymentCancelled(Payment::with('driver.user')->findOrFail($paymentId));

                return $show($paymentId);
            });
    }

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
