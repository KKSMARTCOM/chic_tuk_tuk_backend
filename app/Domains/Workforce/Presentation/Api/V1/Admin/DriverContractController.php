<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Workforce\Application\Journal\WorkforceJournal;
use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Workforce\Application\Actions\ConfirmDriverContractStart;
use App\Domains\Workforce\Application\Actions\DeleteDriverContract;
use App\Domains\Workforce\Application\Actions\EndDriverContract;
use App\Domains\Workforce\Application\Actions\ListAssignableVehicles;
use App\Domains\Workforce\Application\Actions\ListDriverContracts;
use App\Domains\Workforce\Application\Actions\PostponeDriverContractStart;
use App\Domains\Workforce\Application\Actions\ReopenDriverContract;
use App\Domains\Workforce\Application\Actions\ShowDriverContractDetail;
use App\Domains\Workforce\Application\Actions\UpdateDriverContract;
use App\Domains\Workforce\Application\Data\DriverContractStartDateData;
use App\Domains\Workforce\Application\Data\EndDriverContractData;
use App\Domains\Workforce\Application\Data\UpdateDriverContractData;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Les contrats agents, vus de l'administration — ex-Admin\DriverContractController (F4).
 *
 * Pas de création ici : un contrat agent naît avec l'agent, depuis sa création ou son
 * édition. Les écritures renvoient la fiche du contrat à jour.
 */
final class DriverContractController
{
    /** Chaque écriture est tracée APRÈS sa réussite : voir `WorkforceJournal`. */
    public function __construct(private readonly WorkforceJournal $journal) {}

    public function index(Request $request, ListDriverContracts $list): JsonResponse
    {
        try {
            return response()->json($list($request->query()));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la liste des contrats agents',
                'La liste des contrats n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVER_CONTRACTS_FAILED');
        }
    }

    public function assignableVehicles(Request $request, ListAssignableVehicles $list): JsonResponse
    {
        try {
            return response()->json($list());
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la liste des véhicules assignables',
                'Les véhicules n\'ont pas pu être chargés. Réessayez.', 'ASSIGNABLE_VEHICLES_FAILED');
        }
    }

    public function show(Request $request, string $contractId, ShowDriverContractDetail $show): JsonResponse
    {
        try {
            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la fiche du contrat agent',
                'La fiche de ce contrat n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVER_CONTRACT_FAILED');
        }
    }

    public function update(
        Request $request,
        string $contractId,
        UpdateDriverContractData $data,
        UpdateDriverContract $update,
        ShowDriverContractDetail $show,
    ): JsonResponse {
        try {
            $contract = DriverContract::findOrFail($contractId);
            $update($contract, $data);
            $this->journal->driverContractUpdated($contract->refresh()->load('driver.user'));

            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la modification du contrat agent',
                'Ce contrat n\'a pas pu être modifié.', 'DRIVER_CONTRACT_UPDATE_FAILED');
        }
    }

    public function end(
        Request $request,
        string $contractId,
        EndDriverContractData $data,
        EndDriverContract $end,
        ShowDriverContractDetail $show,
    ): JsonResponse {
        try {
            $contract = DriverContract::findOrFail($contractId);
            $end($contract, $data);
            $this->journal->driverContractEnded($contract->refresh()->load('driver.user'), $data->endReason);

            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la clôture du contrat agent',
                'Ce contrat n\'a pas pu être terminé.', 'DRIVER_CONTRACT_END_FAILED');
        }
    }

    /** Le début effectif : la date réelle, aujourd'hui ou avant. */
    public function confirmStart(
        Request $request,
        string $contractId,
        DriverContractStartDateData $data,
        ConfirmDriverContractStart $confirm,
        ShowDriverContractDetail $show,
    ): JsonResponse {
        try {
            $result = $confirm(DriverContract::findOrFail($contractId), $data->startDate);
            $this->journal->driverContractStartConfirmed($result->contract->load('driver.user'), $result->generatedPayments);

            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la confirmation du début du contrat agent',
                'Le début de ce contrat n\'a pas pu être confirmé.', 'DRIVER_CONTRACT_CONFIRM_START_FAILED');
        }
    }

    /** Une nouvelle date prévue, tant que le début n'est pas confirmé. */
    public function postponeStart(
        Request $request,
        string $contractId,
        DriverContractStartDateData $data,
        PostponeDriverContractStart $postpone,
        ShowDriverContractDetail $show,
    ): JsonResponse {
        try {
            $contract = DriverContract::findOrFail($contractId);
            $previous = $contract->start_date->toDateString();
            $contract = $postpone($contract, $data->startDate);
            $this->journal->driverContractStartPostponed($contract->load('driver.user'), $previous);

            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'le report du début du contrat agent',
                'Le début prévu de ce contrat n\'a pas pu être reporté.', 'DRIVER_CONTRACT_POSTPONE_START_FAILED');
        }
    }

    public function reopen(
        Request $request,
        string $contractId,
        ReopenDriverContract $reopen,
        ShowDriverContractDetail $show,
        FleetNotifications $notifier,
    ): JsonResponse {
        try {
            $contract = $reopen(DriverContract::findOrFail($contractId));
            $this->journal->driverContractReopened($contract->load('driver.user'));
            // Après la transaction : le propriétaire voyait son véhicule immobilisé.
            if ($contract->vehicle) {
                $notifier->vehicleBackAfterReopen($contract->vehicle);
            }

            return response()->json($show($contractId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la réouverture du contrat agent',
                'La fin de ce contrat n\'a pas pu être annulée.', 'DRIVER_CONTRACT_REOPEN_FAILED');
        }
    }

    public function destroy(Request $request, string $contractId, DeleteDriverContract $delete): Response|JsonResponse
    {
        try {
            $contract = DriverContract::with('driver.user')->findOrFail($contractId);
            $delete($contract);
            $this->journal->driverContractDeleted($contract->id, $contract->driver);

            return response()->noContent();
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la suppression du contrat agent',
                'Ce contrat n\'a pas pu être supprimé.', 'DRIVER_CONTRACT_DELETE_FAILED');
        }
    }

    private function failure(\Throwable $e, Request $request, string $what, string $message, string $code): JsonResponse
    {
        Log::error("Erreur lors de {$what} : ".$e->getMessage(), [
            'exception' => $e,
            'user_id' => $request->user()?->id,
        ]);

        return response()->json(['message' => $message, 'code' => $code], 500);
    }
}
