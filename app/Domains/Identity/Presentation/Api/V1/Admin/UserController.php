<?php

namespace App\Domains\Identity\Presentation\Api\V1\Admin;

use App\Domains\Identity\Application\Actions\CreateAdminUser;
use App\Domains\Identity\Application\Actions\DeleteAdminUser;
use App\Domains\Identity\Application\Actions\FindAdminUser;
use App\Domains\Identity\Application\Actions\ListAdminUsers;
use App\Domains\Identity\Application\Actions\SetAdminUserStatus;
use App\Domains\Identity\Application\Actions\UpdateAdminUser;
use App\Domains\Identity\Application\Actions\UpdateAdminUserPassword;
use App\Domains\Identity\Application\Data\AdminUserFormData;
use App\Domains\Identity\Application\Data\AdminUserListItemData;
use App\Domains\Identity\Application\Data\AdminUserPageData;
use App\Domains\Identity\Application\Data\SetAdminUserStatusData;
use App\Domains\Identity\Application\Data\UpdateAdminUserPasswordData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Shared\Data\MessageData;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les comptes administrateurs — ex-Admin\UserController.
 *
 * Partout : `403 ROLE_BEYOND_ACTOR` quand le rôle donné, ou celui du compte visé, porte
 * une permission que l'auteur n'a pas.
 */
#[Group('Identity — Admin')]
final class UserController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `IdentityJournal`. */
    public function __construct(private readonly IdentityJournal $journal) {}

    /** Les comptes administrateurs, filtrés, triés et paginés. */
    public function index(Request $request, ListAdminUsers $list): AdminUserPageData
    {
        return $this->guard($request, 'la liste des administrateurs', 'La liste des administrateurs n\'a pas pu être chargée. Réessayez.', 'ADMIN_USERS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Créer un compte administrateur.
     *
     * @status 201
     */
    public function store(Request $request, AdminUserFormData $data, CreateAdminUser $create): AdminUserListItemData
    {
        return $this->guard($request, 'la création de l\'administrateur', 'Cet administrateur n\'a pas pu être créé.', 'ADMIN_USER_CREATE_FAILED', function () use ($request, $data, $create) {
            $user = $create($request->user(), $data);
            $this->journal->accountCreated($user);

            return AdminUserListItemData::fromModel($user->load('roles'))->created();
        });
    }

    /**
     * Modifier un compte administrateur.
     *
     * `409 USER_SELF_ROLE_CHANGE` : on ne change pas son propre rôle.
     * `409 USER_SELF_DEACTIVATION` : on ne se désactive pas soi-même.
     */
    public function update(Request $request, string $userId, FindAdminUser $find, AdminUserFormData $data, UpdateAdminUser $update): AdminUserListItemData
    {
        return $this->guard($request, 'la modification de l\'administrateur', 'Cet administrateur n\'a pas pu être modifié.', 'ADMIN_USER_UPDATE_FAILED', function () use ($request, $userId, $find, $data, $update) {
            $user = $update($request->user(), $find($userId), $data);
            $this->journal->accountUpdated($user);

            return AdminUserListItemData::fromModel($user->load('roles'));
        });
    }

    /**
     * Activer ou désactiver un compte administrateur.
     *
     * Désactiver coupe ses sessions ouvertes. `409 USER_SELF_DEACTIVATION` : on ne se
     * désactive pas soi-même.
     */
    public function setStatus(Request $request, string $userId, FindAdminUser $find, SetAdminUserStatusData $data, SetAdminUserStatus $setStatus): MessageData
    {
        return $this->guard($request, 'le statut de l\'administrateur', 'Le statut n\'a pas pu être mis à jour.', 'ADMIN_USER_STATUS_FAILED', function () use ($request, $userId, $find, $data, $setStatus) {
            $target = $find($userId);
            $setStatus($request->user(), $target, $data->isActive);
            $this->journal->accountStatusChanged($target, $data->isActive);

            return new MessageData('Statut du compte mis à jour avec succès.');
        });
    }

    /**
     * Définir le mot de passe d'un compte administrateur.
     *
     * Ses sessions ouvertes sont coupées.
     */
    public function updatePassword(Request $request, string $userId, FindAdminUser $find, UpdateAdminUserPasswordData $data, UpdateAdminUserPassword $update): MessageData
    {
        return $this->guard($request, 'le mot de passe de l\'administrateur', 'Le mot de passe n\'a pas pu être mis à jour.', 'ADMIN_USER_PASSWORD_FAILED', function () use ($request, $userId, $find, $data, $update) {
            $target = $find($userId);
            $update($request->user(), $target, $data);
            $this->journal->accountPasswordSet($target);

            return new MessageData('Mot de passe mis à jour avec succès.');
        });
    }

    /**
     * Supprimer un compte administrateur.
     *
     * `409 USER_SELF_DELETION` (son propre compte), `409 USER_NOT_DELETABLE` (des
     * réservations sont enregistrées à son nom : le désactiver à la place).
     */
    public function destroy(Request $request, string $userId, FindAdminUser $find, DeleteAdminUser $delete): Response
    {
        return $this->guard($request, 'la suppression de l\'administrateur', 'Cet administrateur n\'a pas pu être supprimé.', 'ADMIN_USER_DELETE_FAILED', function () use ($request, $userId, $find, $delete) {
            $target = $find($userId);
            $label = $this->journal->accountLabel($target);
            $delete($request->user(), $target);
            $this->journal->accountDeleted($target->id, $label);

            return response()->noContent();
        });
    }
}
