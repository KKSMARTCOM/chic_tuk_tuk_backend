<?php

namespace App\Domains\Fleet\Presentation\Api\V1\Admin;

use App\Domains\Fleet\Application\Actions\CreateOwner;
use App\Domains\Fleet\Application\Actions\DeleteOwner;
use App\Domains\Fleet\Application\Actions\FindOwner;
use App\Domains\Fleet\Application\Actions\ListAvailableVehicles;
use App\Domains\Fleet\Application\Actions\ListOwnerFilterOptions;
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

    /**
     * La liste des propriétaires, paginée.
     *
     * Un propriétaire est un compte de profil `owner` portant le rôle `proprietaire`. Chaque ligne
     * porte ses véhicules ; `stats` compte tous les propriétaires, pas la seule page.
     */
    #[QueryParameter('filter[search]', 'Contenu dans le nom, l\'e-mail ou le téléphone.', type: 'string')]
    #[QueryParameter('filter[is_active]', 'Comptes actifs (`1`) ou désactivés (`0`).', type: 'string')]
    #[QueryParameter('sort', 'Un de `created_at`, `name`, `email`, `is_active` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Propriétaires par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListOwners $list): AdminOwnerPageData
    {
        return $this->guard($request, 'la liste des propriétaires',
            'La liste des propriétaires n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNERS_FAILED',
            fn () => $list($request->query()));
    }

    /**
     * Les propriétaires, pour le menu « Propriétaire » d'une liste.
     *
     * Tous les propriétaires par nom, comptes désactivés compris. `hint` porte leurs véhicules, ou
     * « Compte inactif ». Une seule des permissions suffit.
     */
    public function filterOptions(Request $request, ListOwnerFilterOptions $list): FilterOptionsData
    {
        return $this->guard($request, 'le menu des propriétaires',
            'Les propriétaires n\'ont pas pu être chargés. Réessayez.', 'OWNER_FILTER_OPTIONS_FAILED',
            fn () => $list());
    }

    /**
     * La fiche d'un propriétaire, celle du formulaire de modification.
     *
     * Un véhicule conduit par un agent y est en lecture seule : la modification ignore ce qu'on
     * envoie pour lui.
     */
    public function show(Request $request, string $ownerId, ShowOwnerDetail $show): AdminOwnerDetailData
    {
        return $this->guard($request, 'la fiche du propriétaire',
            'La fiche de ce propriétaire n\'a pas pu être chargée. Réessayez.', 'ADMIN_OWNER_FAILED',
            fn () => $show($ownerId));
    }

    /**
     * Le dossier d'un propriétaire en un appel.
     *
     * Ses chiffres, ses véhicules avec leur état et leurs contrats, puis ses dernières fiches,
     * derniers versements, derniers paiements et dernières lignes du journal. Chaque bloc vaut
     * `null` quand le compte qui lit n'a pas la permission de le voir.
     */
    public function dossier(Request $request, string $ownerId, ShowOwnerDossier $show): AdminOwnerDossierData
    {
        return $this->guard($request, 'le dossier du propriétaire',
            'Le dossier de ce propriétaire n\'a pas pu être chargé. Réessayez.', 'ADMIN_OWNER_DOSSIER_FAILED',
            fn () => $show($ownerId, $request->user()));
    }

    /**
     * Les véhicules qu'on peut rattacher à un propriétaire.
     *
     * Actifs et sans contrat propriétaire en attente ou en cours. Le propriétaire actuel est
     * nommé : rattacher un véhicule qui en a déjà un est un transfert, à confirmer.
     *
     * @return list<AdminAvailableVehicleData>
     */
    #[QueryParameter('owner_id', 'Le propriétaire en cours de modification : ses propres véhicules sont écartés.', type: 'string')]
    public function availableVehicles(Request $request, ListAvailableVehicles $list): array
    {
        return $this->guard($request, 'les véhicules disponibles',
            'La liste des véhicules n\'a pas pu être chargée. Réessayez.', 'ADMIN_AVAILABLE_VEHICLES_FAILED',
            fn () => $list($request->query('owner_id')));
    }

    /**
     * Crée un propriétaire, avec ses véhicules et, s'il y a lieu, leurs contrats.
     *
     * Le statut du compte (`is_active`) n'est lu qu'avec la permission `manage-owner-accounts` :
     * sans elle, le compte naît actif, sans refus.
     *
     * Refus :
     * - `409 VEHICLE_TRANSFER_UNCONFIRMED` : le véhicule a déjà un propriétaire, et `confirm_transfer`
     *   n'est pas envoyé (`vehicle_number`, `current_owner_name` dans la réponse) ;
     * - `409 VEHICLE_UNDER_CONTRACT` : le véhicule est sous contrat avec son propriétaire actuel, il
     *   ne se transfère pas ;
     * - `409 VEHICLE_HAS_ACTIVE_CONTRACT` : un véhicule n'a jamais deux contrats actifs ;
     * - `403 CONTRACT_AMOUNT_LOCKED` : le montant total ne suit pas la durée choisie, et seul un
     *   administrateur peut le changer.
     */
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

    /**
     * Modifie un propriétaire, ses véhicules et leurs contrats.
     *
     * Sans `manage-owner-accounts`, le statut envoyé est ignoré : le compte garde le sien. Un
     * véhicule conduit par un agent ne change pas. Mêmes refus que la création :
     * `409 VEHICLE_TRANSFER_UNCONFIRMED`, `409 VEHICLE_UNDER_CONTRACT`,
     * `409 VEHICLE_HAS_ACTIVE_CONTRACT`, `403 CONTRACT_AMOUNT_LOCKED`.
     */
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

    /**
     * Active ou désactive le compte d'un propriétaire.
     *
     * Réservé à la permission `manage-owner-accounts`, en plus d'`edit-owners`.
     */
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

    /**
     * Change le mot de passe d'un propriétaire.
     *
     * Le statut éventuellement envoyé n'est lu qu'avec `manage-owner-accounts`.
     */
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

    /**
     * Supprime un propriétaire.
     *
     * Refus : `409 OWNER_NOT_DELETABLE` quand il a un véhicule ou un contrat propriétaire, même
     * terminé ; désactiver son compte à la place.
     */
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
