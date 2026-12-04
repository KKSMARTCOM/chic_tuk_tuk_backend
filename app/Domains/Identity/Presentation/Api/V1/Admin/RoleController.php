<?php

namespace App\Domains\Identity\Presentation\Api\V1\Admin;

use App\Domains\Identity\Application\Actions\CreateRole;
use App\Domains\Identity\Application\Actions\DeleteRole;
use App\Domains\Identity\Application\Actions\FindRole;
use App\Domains\Identity\Application\Actions\ListPermissionCatalog;
use App\Domains\Identity\Application\Actions\ListRoles;
use App\Domains\Identity\Application\Actions\UpdateRole;
use App\Domains\Identity\Application\Data\AdminPermissionCatalogData;
use App\Domains\Identity\Application\Data\AdminRoleDetailData;
use App\Domains\Identity\Application\Data\AdminRoleFormData;
use App\Domains\Identity\Application\Data\AdminRolePageData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les rôles et le catalogue des permissions — ex-Admin\RoleController et
 * Admin\PermissionController. Le catalogue ne s'écrit plus : il n'a que sa lecture.
 */
#[Group('Identity — Admin')]
final class RoleController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `IdentityJournal`. */
    public function __construct(private readonly IdentityJournal $journal) {}

    /** Les rôles, avec leurs comptes et leur nombre de permissions. */
    public function index(Request $request, ListRoles $list): AdminRolePageData
    {
        return $this->guard($request, 'la liste des rôles', 'La liste des rôles n\'a pas pu être chargée. Réessayez.', 'ADMIN_ROLES_FAILED',
            fn () => $list());
    }

    /** La fiche d'un rôle et ses permissions. */
    public function show(Request $request, string $roleId, FindRole $find): AdminRoleDetailData
    {
        return $this->guard($request, 'la fiche du rôle', 'La fiche de ce rôle n\'a pas pu être chargée. Réessayez.', 'ADMIN_ROLE_FAILED',
            fn () => AdminRoleDetailData::fromModel($find($roleId)));
    }

    /** Le catalogue des permissions, regroupées par famille. */
    public function permissions(Request $request, ListPermissionCatalog $list): AdminPermissionCatalogData
    {
        return $this->guard($request, 'le catalogue des permissions', 'Le catalogue des permissions n\'a pas pu être chargé. Réessayez.', 'ADMIN_PERMISSIONS_FAILED',
            fn () => $list());
    }

    /**
     * Créer un rôle.
     *
     * Le nom technique naît du libellé. `403 ROLE_BEYOND_ACTOR` : on ne donne pas une
     * permission qu'on n'a pas soi-même.
     */
    #[Created]
    public function store(Request $request, AdminRoleFormData $data, CreateRole $create): AdminRoleDetailData
    {
        return $this->guard($request, 'la création du rôle', 'Ce rôle n\'a pas pu être créé.', 'ROLE_CREATE_FAILED', function () use ($request, $data, $create) {
            $role = $create($request->user(), $data);
            $this->journal->roleCreated($role);

            return AdminRoleDetailData::fromModel($role->load('permissions'))->created();
        });
    }

    /**
     * Modifier un rôle et ses permissions.
     *
     * `409 ROLE_REFERENCE_LOCKED` : un rôle de référence ne se modifie pas.
     * `403 ROLE_BEYOND_ACTOR` : on ne touche pas à une permission qu'on n'a pas soi-même.
     */
    public function update(Request $request, string $roleId, FindRole $find, AdminRoleFormData $data, UpdateRole $update): AdminRoleDetailData
    {
        return $this->guard($request, 'la modification du rôle', 'Ce rôle n\'a pas pu être modifié.', 'ROLE_UPDATE_FAILED', function () use ($request, $roleId, $find, $data, $update) {
            $role = $update($request->user(), $find($roleId), $data);
            $this->journal->roleUpdated($role);

            return AdminRoleDetailData::fromModel($role);
        });
    }

    /**
     * Supprimer un rôle.
     *
     * `409 ROLE_REFERENCE_LOCKED` (rôle de référence), `409 ROLE_IN_USE` (des comptes le
     * portent), `403 ROLE_BEYOND_ACTOR`.
     */
    #[NoContent]
    public function destroy(Request $request, string $roleId, FindRole $find, DeleteRole $delete): Response
    {
        return $this->guard($request, 'la suppression du rôle', 'Ce rôle n\'a pas pu être supprimé.', 'ROLE_DELETE_FAILED', function () use ($request, $roleId, $find, $delete) {
            $role = $find($roleId);
            $name = $this->journal->roleName($role);
            $delete($request->user(), $role);
            $this->journal->roleDeleted($role->id, $name);

            return response()->noContent();
        });
    }
}
