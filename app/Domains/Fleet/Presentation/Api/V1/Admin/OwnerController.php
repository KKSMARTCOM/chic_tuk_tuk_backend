<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Domains\Fleet\Application\Actions\CreateOwner;
use App\Domains\Fleet\Application\Actions\DeleteOwner;
use App\Domains\Fleet\Application\Actions\FindOwner;
use App\Domains\Fleet\Application\Actions\ListAvailableVehicles;
use App\Domains\Fleet\Application\Actions\ListOwners;
use App\Domains\Fleet\Application\Actions\SetOwnerStatus;
use App\Domains\Fleet\Application\Actions\ShowOwnerDetail;
use App\Domains\Fleet\Application\Actions\ShowOwnerDossier;
use App\Domains\Fleet\Application\Actions\UpdateOwner;
use App\Domains\Fleet\Application\Actions\UpdateOwnerPassword;
use App\Domains\Fleet\Application\Data\CreateOwnerData;
use App\Domains\Fleet\Application\Data\SetOwnerStatusData;
use App\Domains\Fleet\Application\Data\UpdateOwnerData;
use App\Domains\Fleet\Application\Data\UpdateOwnerPasswordData;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Les propriétaires, vus de l'administration — ex-Admin\OwnerController.
 *
 * Mêmes règles de try/catch que le reste de l'API v1 : ValidationException, ApiException
 * et ModelNotFoundException relancées en premier, `\Throwable` et non `\Exception`, le
 * message d'exception au journal seulement.
 */
final class OwnerController
{
    /** Chaque écriture est tracée APRÈS sa réussite : voir `IdentityJournal`. */
    public function __construct(private readonly IdentityJournal $journal) {}

    public function index(Request $request, ListOwners $list): JsonResponse
    {
        try {
            return response()->json($list($request->query()));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la liste des propriétaires',
                'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED');
        }
    }

    public function show(Request $request, string $ownerId, ShowOwnerDetail $show): JsonResponse
    {
        try {
            return response()->json($show($ownerId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la fiche du propriétaire',
                'La fiche de ce propriétaire n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNER_FAILED');
        }
    }

    public function dossier(Request $request, string $ownerId, ShowOwnerDossier $show): JsonResponse
    {
        try {
            return response()->json($show($ownerId, $request->user()));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'le dossier du propriétaire',
                'Le dossier de ce propriétaire n\'a pas pu être chargé. Réessayez.', 'ADMIN_OWNER_DOSSIER_FAILED');
        }
    }

    public function availableVehicles(Request $request, ListAvailableVehicles $list): JsonResponse
    {
        try {
            return response()->json($list($request->query('owner_id')));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'les véhicules disponibles',
                'La liste des véhicules n\'a pas pu être chargée. Réessayez.', 'ADMIN_AVAILABLE_VEHICLES_FAILED');
        }
    }

    public function store(Request $request, CreateOwnerData $data, CreateOwner $create, ShowOwnerDetail $show): JsonResponse
    {
        // Le statut du compte est à l'administrateur seul (2026-10-28) : sans la permission, il naît actif.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = true;
        }

        try {
            $owner = $create($data);
            $this->journal->accountCreated($owner);

            return response()->json($show($owner->id), 201);
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la création du propriétaire',
                'Ce propriétaire n\'a pas pu être créé.', 'OWNER_CREATE_FAILED');
        }
    }

    public function update(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        UpdateOwnerData $data,
        UpdateOwner $update,
        ShowOwnerDetail $show,
    ): JsonResponse {
        // Sans `manage-owner-accounts`, le statut envoyé est ignoré : le compte garde le sien.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = null;
        }

        try {
            $owner = $findOwner($ownerId);
            $update($owner, $data);
            $this->journal->accountUpdated($owner->refresh());

            return response()->json($show($ownerId));
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la modification du propriétaire',
                'Ce propriétaire n\'a pas pu être modifié.', 'OWNER_UPDATE_FAILED');
        }
    }

    public function setStatus(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        SetOwnerStatusData $data,
        SetOwnerStatus $setStatus,
    ): JsonResponse {
        try {
            $owner = $findOwner($ownerId);
            $setStatus($owner, $data->isActive);
            $this->journal->accountStatusChanged($owner, $data->isActive);

            return response()->json(['message' => 'Statut du compte mis à jour avec succès.']);
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'le statut du propriétaire',
                'Le statut n\'a pas pu être mis à jour.', 'OWNER_STATUS_FAILED');
        }
    }

    public function updatePassword(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        UpdateOwnerPasswordData $data,
        UpdateOwnerPassword $update,
    ): JsonResponse {
        // Sans `manage-owner-accounts`, le statut envoyé est ignoré : le compte garde le sien.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = null;
        }

        try {
            $owner = $findOwner($ownerId);
            $update($owner, $data);
            $this->journal->accountPasswordSet($owner);

            return response()->json(['message' => 'Mot de passe mis à jour avec succès.']);
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'le mot de passe du propriétaire',
                'Le mot de passe n\'a pas pu être mis à jour.', 'OWNER_PASSWORD_FAILED');
        }
    }

    public function destroy(Request $request, string $ownerId, FindOwner $findOwner, DeleteOwner $delete): Response|JsonResponse
    {
        try {
            $owner = $findOwner($ownerId);
            $label = $this->journal->accountLabel($owner);
            $delete($owner);
            $this->journal->accountDeleted($owner->id, $label);

            return response()->noContent();
        } catch (ValidationException|ApiException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->failure($e, $request, 'la suppression du propriétaire',
                'Ce propriétaire n\'a pas pu être supprimé.', 'OWNER_DELETE_FAILED');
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
