<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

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
use App\Domains\Fleet\Application\Data\AdminAvailableVehicleData;
use App\Domains\Fleet\Application\Data\AdminOwnerDetailData;
use App\Domains\Fleet\Application\Data\AdminOwnerDossierData;
use App\Domains\Fleet\Application\Data\AdminOwnerPageData;
use App\Domains\Fleet\Application\Data\CreateOwnerData;
use App\Domains\Fleet\Application\Data\SetOwnerStatusData;
use App\Domains\Fleet\Application\Data\UpdateOwnerData;
use App\Domains\Fleet\Application\Data\UpdateOwnerPasswordData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Shared\Data\MessageData;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les propriétaires, vus de l'administration — ex-Admin\OwnerController.
 *
 * Les comptes propriétaires sont des comptes : leurs traces vont à `IdentityJournal`.
 */
#[Group('Fleet — Admin')]
final class OwnerController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `IdentityJournal`. */
    public function __construct(private readonly IdentityJournal $journal) {}

    public function index(Request $request, ListOwners $list): AdminOwnerPageData
    {
        return $this->guard($request, 'la liste des propriétaires',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $ownerId, ShowOwnerDetail $show): AdminOwnerDetailData
    {
        return $this->guard($request, 'la fiche du propriétaire',
            'La fiche de ce propriétaire n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNER_FAILED',
            fn () => $show($ownerId));
    }

    public function dossier(Request $request, string $ownerId, ShowOwnerDossier $show): AdminOwnerDossierData
    {
        return $this->guard($request, 'le dossier du propriétaire',
            'Le dossier de ce propriétaire n\'a pas pu être chargé. Réessayez.', 'ADMIN_OWNER_DOSSIER_FAILED',
            fn () => $show($ownerId, $request->user()));
    }

    /** @return list<AdminAvailableVehicleData> */
    public function availableVehicles(Request $request, ListAvailableVehicles $list): array
    {
        return $this->guard($request, 'les véhicules disponibles',
            'La liste des véhicules n\'a pas pu être chargée. Réessayez.', 'ADMIN_AVAILABLE_VEHICLES_FAILED',
            fn () => $list($request->query('owner_id')));
    }

    #[Created]
    public function store(Request $request, CreateOwnerData $data, CreateOwner $create, ShowOwnerDetail $show): AdminOwnerDetailData
    {
        // Le statut du compte est à l'administrateur seul (2026-10-28) : sans la permission, il naît actif.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = true;
        }

        return $this->guard($request, 'la création du propriétaire', 'Ce propriétaire n\'a pas pu être créé.', 'OWNER_CREATE_FAILED',
            function () use ($data, $create, $show) {
                $owner = $create($data);
                $this->journal->accountCreated($owner);

                return $show($owner->id)->created();
            });
    }

    public function update(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        UpdateOwnerData $data,
        UpdateOwner $update,
        ShowOwnerDetail $show,
    ): AdminOwnerDetailData {
        // Sans `manage-owner-accounts`, le statut envoyé est ignoré : le compte garde le sien.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = null;
        }

        return $this->guard($request, 'la modification du propriétaire', 'Ce propriétaire n\'a pas pu être modifié.', 'OWNER_UPDATE_FAILED',
            function () use ($ownerId, $findOwner, $data, $update, $show) {
                $owner = $findOwner($ownerId);
                $update($owner, $data);
                $this->journal->accountUpdated($owner->refresh());

                return $show($ownerId);
            });
    }

    public function setStatus(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        SetOwnerStatusData $data,
        SetOwnerStatus $setStatus,
    ): MessageData {
        return $this->guard($request, 'le statut du propriétaire', 'Le statut n\'a pas pu être mis à jour.', 'OWNER_STATUS_FAILED',
            function () use ($ownerId, $findOwner, $data, $setStatus) {
                $owner = $findOwner($ownerId);
                $setStatus($owner, $data->isActive);
                $this->journal->accountStatusChanged($owner, $data->isActive);

                return new MessageData('Statut du compte mis à jour avec succès.');
            });
    }

    public function updatePassword(
        Request $request,
        string $ownerId,
        FindOwner $findOwner,
        UpdateOwnerPasswordData $data,
        UpdateOwnerPassword $update,
    ): MessageData {
        // Sans `manage-owner-accounts`, le statut envoyé est ignoré : le compte garde le sien.
        if (! $request->user()->can('manage-owner-accounts')) {
            $data->isActive = null;
        }

        return $this->guard($request, 'le mot de passe du propriétaire', 'Le mot de passe n\'a pas pu être mis à jour.', 'OWNER_PASSWORD_FAILED',
            function () use ($ownerId, $findOwner, $data, $update) {
                $owner = $findOwner($ownerId);
                $update($owner, $data);
                $this->journal->accountPasswordSet($owner);

                return new MessageData('Mot de passe mis à jour avec succès.');
            });
    }

    #[NoContent]
    public function destroy(Request $request, string $ownerId, FindOwner $findOwner, DeleteOwner $delete): Response
    {
        return $this->guard($request, 'la suppression du propriétaire', 'Ce propriétaire n\'a pas pu être supprimé.', 'OWNER_DELETE_FAILED',
            function () use ($ownerId, $findOwner, $delete) {
                $owner = $findOwner($ownerId);
                $label = $this->journal->accountLabel($owner);
                $delete($owner);
                $this->journal->accountDeleted($owner->id, $label);

                return response()->noContent();
            });
    }
}
