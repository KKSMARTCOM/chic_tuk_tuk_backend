<?php

namespace App\Domains\Workforce\Presentation\Api\V1\Admin;

use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Domains\Workforce\Application\Actions\CreateDriver;
use App\Domains\Workforce\Application\Actions\DeleteDriver;
use App\Domains\Workforce\Application\Actions\ListDriverFilterOptions;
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
use App\Shared\Data\FilterOptionsData;
use App\Shared\Data\MessageData;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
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

    /**
     * La liste des agents, paginée.
     *
     * Chaque ligne porte `id`, l'identifiant de l'agent, qui adresse toutes les autres routes, et
     * `user_id`, celui de son compte. `stats` compte tous les agents, pas la seule page.
     *
     * Refus : `400 INVALID_LIST_QUERY` pour un tri ou un filtre hors liste.
     */
    #[QueryParameter('filter[search]', 'Contenu dans le nom, l\'e-mail, le téléphone, le numéro de permis ou l\'immatriculation du véhicule actuel.', type: 'string')]
    #[QueryParameter('filter[is_active]', 'Comptes actifs (`1`) ou désactivés (`0`).', type: 'string')]
    #[QueryParameter('filter[is_available]', 'Agents disponibles (`1`) ou non (`0`).', type: 'string')]
    #[QueryParameter('sort', 'Un de `created_at`, `name`, `email`, `is_active`, `total_trips`, `vehicle_number` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Agents par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListDrivers $list): AdminDriverPageData
    {
        return $this->guard($request, 'la liste des agents',
            'La liste des agents n\'a pas pu être chargée. Réessayez.', 'ADMIN_DRIVERS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Les agents, pour le menu « Agent » d'une liste.
     *
     * Tous les agents par nom, comptes désactivés compris. `hint` porte le véhicule du contrat en
     * cours, ou « Compte inactif », avec `view-drivers` ou `view-payments` ; sinon il est vide. Une seule
     * des permissions suffit.
     */
    public function filterOptions(Request $request, ListDriverFilterOptions $list): FilterOptionsData
    {
        return $this->guard($request, 'le menu des agents',
            'Les agents n\'ont pas pu être chargés. Réessayez.', 'DRIVER_FILTER_OPTIONS_FAILED',
            fn () => $list($request->user()));
    }

    /**
     * Le dossier d'un agent.
     *
     * `{driverId}` est l'identifiant de l'agent, pas celui de son compte. `active_contract` est
     * `null` sans contrat en cours ; un contrat provisoire y paraît avec sa date de début prévue.
     * `internal_assignment` porte son affectation interne en cours, sans paiement.
     */
    public function show(Request $request, string $driverId, ShowDriverDetail $show): AdminDriverDetailData
    {
        return $this->guard($request, 'le dossier de l\'agent',
            'Le dossier de cet agent n\'a pas pu être chargé. Réessayez.', 'ADMIN_DRIVER_FAILED',
            fn () => $show($driverId));
    }

    /**
     * Les propriétaires qui ont un véhicule à confier à un nouvel agent.
     *
     * Seuls les véhicules actifs et sans agent sont proposés ; un véhicule en préparation ne l'est
     * qu'une fois toutes ses étapes faites, l'arrivée de l'agent exceptée.
     *
     * @return list<AdminOwnerOptionData>
     */
    public function ownersForNewContract(Request $request, ListOwnersForNewContract $list): array
    {
        return $this->guard($request, 'les propriétaires proposés',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list());
    }

    /**
     * Les propriétaires dont un véhicule attend la reconduction du contrat de son ancien agent.
     *
     * Un véhicule y figure quand son contrat propriétaire est actif, qu'il n'a plus d'agent et qu'un
     * contrat agent s'y est terminé.
     *
     * @return list<AdminOwnerRenewalOptionData>
     */
    public function ownersForRenewal(Request $request, ListOwnersForRenewal $list): array
    {
        return $this->guard($request, 'les propriétaires proposés pour reconduction',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list());
    }

    /**
     * Crée un agent, son compte et, le plus souvent, son premier contrat.
     *
     * `contract_mode` vaut `new` (un véhicule libre d'un propriétaire) ou `renewal` (un véhicule
     * qui attend la reconduction du contrat de son ancien agent).
     * En `new`, sans propriétaire ni véhicule, l'agent naît sans contrat (`active_contract` à `null`).
     *
     * Le contrat naît PROVISOIRE : ni paiement, ni fin, ni pause tant que son début n'est pas
     * confirmé (`POST /admin/driver-contracts/{contractId}/confirm-start`), et sa date prévue n'est
     * jamais passée. Les dates seules sont des jours du Bénin. Renvoie le dossier de l'agent.
     *
     * Refus : un refus d'affectation (`VEHICLE_ALREADY_ASSIGNED`, `OWNER_HAS_NO_FREE_VEHICLE`, `VEHICLE_AWAITS_RENEWAL`, `VEHICLE_WITHOUT_CONTRACT`, `DRIVER_ACCOUNT_DISABLED`, `DRIVER_INTERNALLY_ASSIGNED_ELSEWHERE`) est rendu en `422 DRIVER_CREATE_FAILED`, avec
     * son message ; une étape de préparation non faite, en `422` sur son champ.
     */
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

    /**
     * Modifie un agent ; aussi en `PATCH`, au même corps.
     *
     * Avec un contrat en cours, seules ses informations changent. Sans contrat en cours,
     * `owner_mode` décide : `none` ne modifie que les informations ; `existing` (un véhicule libre)
     * ou `renewal` (une reconduction) crée un contrat provisoire, et ses champs deviennent requis —
     * date prévue jamais passée, en jour du Bénin.
     *
     * Refus : un refus d'affectation (`VEHICLE_ALREADY_ASSIGNED`, `OWNER_HAS_NO_FREE_VEHICLE`, `VEHICLE_AWAITS_RENEWAL`, `VEHICLE_WITHOUT_CONTRACT`, `DRIVER_ACCOUNT_DISABLED`, `DRIVER_INTERNALLY_ASSIGNED_ELSEWHERE`) est rendu en `422 DRIVER_UPDATE_FAILED`, avec
     * son message.
     */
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

    /**
     * Active ou désactive le compte d'un agent.
     *
     * Refus : `409 DRIVER_ACCOUNT_IN_SERVICE` pour désactiver un agent en service : terminer son
     * contrat ou son affectation ferme son compte.
     */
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

    /** Pose un nouveau mot de passe sur le compte d'un agent. */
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

    /**
     * Supprime un agent et son compte.
     *
     * Refus : `409 DRIVER_NOT_DELETABLE` quand l'agent a des courses en cours.
     */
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
