<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Domains\Workforce\Application\Actions\CreateDriver;
use App\Domains\Workforce\Application\Actions\DeleteDriver;
use App\Domains\Workforce\Application\Actions\ListDrivers;
use App\Domains\Workforce\Application\Actions\ListOwnersForNewContract;
use App\Domains\Workforce\Application\Actions\ListOwnersForRenewal;
use App\Domains\Workforce\Application\Actions\ShowDriverDetail;
use App\Domains\Workforce\Application\Actions\ToggleDriverStatus;
use App\Domains\Workforce\Application\Actions\UpdateDriver;
use App\Domains\Workforce\Application\Actions\UpdateDriverPassword;
use App\Domains\Workforce\Application\Data\AdminDriverDetailData;
use App\Domains\Workforce\Application\Data\AdminDriverPageData;
use App\Domains\Workforce\Application\Data\AdminOwnerOptionData;
use App\Domains\Workforce\Application\Data\AdminOwnerRenewalOptionData;
use App\Domains\Workforce\Application\Data\CreateDriverData;
use App\Domains\Workforce\Application\Data\ToggleDriverStatusData;
use App\Domains\Workforce\Application\Data\UpdateDriverData;
use App\Domains\Workforce\Application\Data\UpdateDriverPasswordData;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Data\MessageData;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les agents, vus de l'administration — ex-Admin\DriverController.
 *
 * Les écritures qui touchent un agent renvoient son dossier à jour.
 */
#[Group('Workforce — Admin')]
final class DriverController
{
    use GuardsInternalFailures;

    /** Chaque écriture est tracée APRÈS sa réussite : voir `IdentityJournal`. */
    public function __construct(private readonly IdentityJournal $journal) {}

    public function index(Request $request, ListDrivers $list): AdminDriverPageData
    {
        return $this->guard($request, 'la liste des agents',
            'La liste des agents n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVERS_FAILED',
            fn () => $list($request->query()));
    }

    public function show(Request $request, string $driverId, ShowDriverDetail $show): AdminDriverDetailData
    {
        return $this->guard($request, 'le dossier de l\'agent',
            'Le dossier de cet agent n\'a pas pu être chargé. Réessayez.', 'ADMIN_DRIVER_FAILED',
            fn () => $show($driverId));
    }

    /** @return list<AdminOwnerOptionData> */
    public function ownersForNewContract(Request $request, ListOwnersForNewContract $list): array
    {
        return $this->guard($request, 'les propriétaires proposés',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list());
    }

    /** @return list<AdminOwnerRenewalOptionData> */
    public function ownersForRenewal(Request $request, ListOwnersForRenewal $list): array
    {
        return $this->guard($request, 'les propriétaires proposés pour reconduction',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list());
    }

    #[Created]
    public function store(Request $request, CreateDriverData $data, CreateDriver $create, ShowDriverDetail $show): AdminDriverDetailData
    {
        return $this->guard($request, 'la création de l\'agent', 'Cet agent n\'a pas pu être créé.', 'DRIVER_CREATE_FAILED',
            function () use ($data, $create, $show) {
                $user = $create($data);
                $this->journal->accountCreated($user, $user->driver);

                return $show($user->driver->id)->created();
            });
    }

    public function update(
        Request $request,
        string $driverId,
        UpdateDriverData $data,
        UpdateDriver $update,
        ShowDriverDetail $show,
    ): AdminDriverDetailData {
        return $this->guard($request, 'la modification de l\'agent', 'Cet agent n\'a pas pu être modifié.', 'DRIVER_UPDATE_FAILED',
            function () use ($driverId, $data, $update, $show) {
                $driver = Driver::findOrFail($driverId);
                $update($driver, $data);
                $driver->refresh()->load('user');
                if ($driver->user) {
                    $this->journal->accountUpdated($driver->user, $driver);
                }

                return $show($driverId);
            });
    }

    public function toggleStatus(
        Request $request,
        string $driverId,
        ToggleDriverStatusData $data,
        ToggleDriverStatus $toggle,
    ): MessageData {
        return $this->guard($request, 'le statut de l\'agent', 'Le statut n\'a pas pu être mis à jour.', 'DRIVER_STATUS_FAILED',
            function () use ($driverId, $data, $toggle) {
                $driver = Driver::with('user')->findOrFail($driverId);
                $toggle($driver, $data->isActive);
                if ($driver->user) {
                    $this->journal->accountStatusChanged($driver->user, $data->isActive, $driver);
                }

                return new MessageData('Statut du compte mis à jour avec succès.');
            });
    }

    public function updatePassword(
        Request $request,
        string $driverId,
        UpdateDriverPasswordData $data,
        UpdateDriverPassword $update,
    ): MessageData {
        return $this->guard($request, 'le mot de passe de l\'agent', 'Le mot de passe n\'a pas pu être mis à jour.', 'DRIVER_PASSWORD_FAILED',
            function () use ($driverId, $data, $update) {
                $driver = Driver::with('user')->findOrFail($driverId);
                $update($driver, $data);
                if ($driver->user) {
                    $this->journal->accountPasswordSet($driver->user, $driver);
                }

                return new MessageData('Mot de passe mis à jour avec succès.');
            });
    }

    #[NoContent]
    public function destroy(Request $request, string $driverId, DeleteDriver $delete): Response
    {
        return $this->guard($request, 'la suppression de l\'agent', 'Cet agent n\'a pas pu être supprimé.', 'DRIVER_DELETE_FAILED',
            function () use ($driverId, $delete) {
                $driver = Driver::with('user')->findOrFail($driverId);
                $label = $driver->user ? $this->journal->accountLabel($driver->user) : 'd\'un agent';
                $delete($driver);
                $this->journal->accountDeleted($driver->id, $label);

                return response()->noContent();
            });
    }
}
