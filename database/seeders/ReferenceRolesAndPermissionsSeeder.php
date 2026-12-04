<?php

namespace Database\Seeders;

use App\Domains\Identity\Domain\Models\Permission;
use App\Domains\Identity\Domain\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Source de vérité unique des rôles, des permissions et de leurs attributions.
 *
 * ## Pourquoi ce seeder existe
 *
 * Le 2026-09-17, deux divergences entre la base de développement et la production
 * ont été relevées le même jour, et chacune a coûté un aller-retour :
 *
 * - le rôle `lecteur` portait le libellé « Lecteur » en local et « Utilisateur » en
 *   ligne ;
 * - le rôle `proprietaire` avait `view-dashboard` en local et pas en ligne, ce qui
 *   vidait la barre latérale du front `client` pour un propriétaire.
 *
 * Les deux avaient la même cause. Le rôle `lecteur` n'était créé par AUCUN seeder :
 * il avait été ajouté à la main dans chaque environnement, indépendamment. Et
 * `RoleAndPermissionSeeder` utilisait `firstOrCreate`, qui ne met jamais à jour un
 * enregistrement existant — même en corrigeant la liste, les libellés n'auraient
 * jamais convergé.
 *
 * Ce fichier remplace trois seeders : `RoleAndPermissionSeeder` et ses deux
 * rustines successives, `AddMissingPermissionsSeeder` et `AddOwnerRoleSeeder`.
 * C'est l'empilement de rustines qui était le mécanisme de la dérive.
 *
 * ## Ce qu'il fait, et ce qu'il défait
 *
 * ⚠️ **Le code fait foi.** `syncPermissions` remet chaque rôle de référence dans
 * l'état décrit ici. C'est pourquoi l'écran d'administration les montre en LECTURE
 * SEULE depuis le 2026-09-26 (U2) : une modification y serait effacée à la prochaine
 * exécution. Les rôles créés à l'écran, eux, ne sont pas touchés. Une permission qui
 * doit durer sur un rôle de référence s'ajoute ici.
 *
 * Il est en revanche non destructif sur les données : il ne supprime ni rôle ni
 * permission, et ne touche pas aux attributions faites directement à un
 * utilisateur.
 *
 * ## Note sur le rôle `lecteur`
 *
 * Son libellé de production, « Utilisateur », et la description historique
 * laissent croire à un accès en lecture. **C'est faux** : sur ses 41 permissions,
 * 27 sont des écritures — `create-drivers`, `manage-payments`, `manage-settings`,
 * `approve-leave-requests`… Il ne lui manque, par rapport à `admin`, que la gestion
 * des rôles et des permissions, et quelques suppressions (propriétaires, véhicules, contrats).
 *
 * Cet état est repris tel quel, sur décision explicite du 2026-09-17, pour ne rien
 * retirer à des comptes en service. Mais le libellé décrit mal ce niveau d'accès :
 * à renommer quand l'occasion se présentera, et à ne pas documenter ailleurs comme
 * un rôle en lecture seule — le `CLAUDE.md` l'a longtemps fait à tort.
 */
final class ReferenceRolesAndPermissionsSeeder extends Seeder
{
    /** Sentinelle : toutes les permissions sauf celles à portée propriétaire. */
    private const TOUTES_SAUF_PROPRIETAIRE = ['*'];

    /** Préfixe des permissions propres au propriétaire, exclues du rôle admin. */
    private const PREFIXE_PROPRIETAIRE = 'view-own-';

    /** Permissions de référence : nom technique => [libellé, description]. */
    private const PERMISSIONS = [
        // Réservations
        'create-bookings' => ['Créer une réservation', 'Créer une réservation'],
        'delete-bookings' => ['Supprimer une réservation', 'Supprimer une réservation'],
        'edit-bookings' => ['Modifier une réservation', 'Modifier une réservation'],
        'manage-bookings' => ['Gérer les réservations', 'Gérer les réservations'],
        'view-bookings' => ['Voir les réservations', 'Voir les réservations'],

        // Circuits
        'create-circuits' => ['Créer un circuit', 'Créer un circuit touristique'],
        'delete-circuits' => ['Supprimer un circuit', 'Supprimer un circuit touristique'],
        'edit-circuits' => ['Modifier un circuit', 'Modifier un circuit touristique'],
        'view-circuits' => ['Voir les circuits', 'Voir la liste des circuits touristiques'],

        // Commissions
        // `manage-commissions` retirée le 2026-09-26 (P1) : une commission s'annule par
        // `delete-commissions`, réservée à l'administrateur.
        'delete-commissions' => ['Annuler une commission', 'Annuler une commission due par un agent'],
        'view-commissions' => ['Voir les commissions', 'Voir les commissions'],

        // Communiqués (2026-10-13). Rédiger et suivre se délègue ; envoyer, relancer et
        // retirer parlent au nom de l'agence, à tous et par e-mail : administrateur seul.
        'draft-announcements' => ['Rédiger les communiqués', 'Rédiger les brouillons de communiqué et consulter leur suivi de lecture'],
        'send-announcements' => ['Envoyer les communiqués', 'Envoyer, relancer ou retirer un communiqué'],

        // Contrats
        // `manage-contracts` retirée le 2026-09-26 (F4) : découpée en ces quatre. Le seeder
        // ne supprime rien, la ligne reste en base sans aucun rôle.
        'create-contracts' => ['Créer un contrat', 'Créer un contrat véhicule ou agent'],
        'delete-contracts' => ['Supprimer un contrat', 'Supprimer un contrat véhicule ou agent'],
        'edit-contracts' => ['Modifier un contrat', 'Modifier un contrat véhicule ou agent'],
        'view-contracts' => ['Voir les contrats', 'Voir les contrats véhicule et agent'],
        // Ajoutée le 2026-10-21, à l'administrateur seul : défaire une fin de contrat agent
        // saisie par erreur (spec état véhicule/agent, §5).
        'reopen-driver-contracts' => ['Annuler la fin d\'un contrat agent', 'Rouvrir un contrat agent terminé par erreur'],
        // Ajoutée le 2026-10-06, à l'administrateur seul : le total d'un contrat propriétaire
        // suit le réglage de sa durée, sauf contrat négocié (`CheckContractTotal`).
        'override-contract-amount' => ['Négocier le montant d\'un contrat', 'Imposer un montant total différent du réglage de la durée'],


        // Tableau de bord
        'view-dashboard' => ['Voir le tableau de bord', 'Accès au tableau de bord'],

        // Journal d'activité
        // Ajoutée le 2026-09-29, à l'administrateur seul : qui a fait quoi, y compris les
        // autres administrateurs.
        'view-activity-log' => ['Voir le journal d\'activité', 'Voir qui a fait quoi dans l\'application'],

        // Fiches de rémunération (2026-09-30). Relire et ajuster se délègue ; valider et
        // envoyer reste à l'administrateur seul.
        'view-remuneration-statements' => ['Voir les fiches de rémunération', 'Consulter les fiches de rémunération des propriétaires'],
        'edit-remuneration-statements' => ['Préparer les fiches de rémunération', 'Générer les brouillons, ajuster les prélèvements et la note'],
        'validate-remuneration-statements' => ['Valider les fiches de rémunération', 'Valider, envoyer ou renvoyer une fiche de rémunération, et régénérer son PDF'],
        // Détachée de la validation le 2026-10-02 : l'utilisateur valide, l'administrateur seul annule.
        'cancel-remuneration-statements' => ['Annuler les fiches de rémunération', 'Annuler une fiche validée, que remplace un brouillon'],
        'purge-remuneration-statements' => ['Vider les fiches annulées', 'Supprimer définitivement les fiches de rémunération annulées et leurs PDF'],

        // Réglages
        // Ajoutée le 2026-09-29, à l'administrateur seul : tarifs des courses, durées et
        // montants des contrats véhicule. `manage-settings`, que porte aussi
        // l'utilisateur, n'est pas réutilisée.
        'manage-business-settings' => ['Régler les tarifs et les contrats', 'Régler le prix des courses et les montants des contrats véhicule'],

        // Agents
        'create-drivers' => ['Créer un chauffeur', 'Créer un chauffeur'],
        'delete-drivers' => ['Supprimer un chauffeur', 'Supprimer un chauffeur'],
        'edit-drivers' => ['Modifier un chauffeur', 'Modifier un chauffeur'],
        // Ajoutée le 2026-10-21, à l'administrateur seul : le départ ferme le compte d'un
        // agent, seul l'administrateur le rouvre (spec état véhicule/agent, §4).
        'manage-driver-accounts' => ['Ouvrir ou fermer le compte d\'un agent', 'Activer ou désactiver le compte d\'un agent'],
        // Ajoutée le 2026-10-28, à l'administrateur seul : activer ou désactiver un propriétaire
        // ne suit plus `edit-owners`, que porte l'utilisateur.
        'manage-owner-accounts' => ['Ouvrir ou fermer le compte d\'un propriétaire', 'Activer ou désactiver le compte d\'un propriétaire'],
        'export-drivers' => ['Exporter les agents', 'Exporter la liste des agents'],
        'import-drivers' => ['Importer des agents', 'Importer des agents via fichier'],
        'view-drivers' => ['Voir les chauffeurs', 'Voir les chauffeurs'],

        // Demandes de pause
        // ⚠️ Libellés passés de « congé » à « pause » le 2026-09-25 : c'est le mot du
        // projet. Les noms techniques `*-leave*` restent — ils traversent les routes et
        // les rôles.
        'approve-leave-requests' => ['Approuver une demande', 'Approuver une demande de pause'],
        'reject-leave-requests' => ['Rejeter une demande', 'Rejeter une demande de pause'],
        'view-leave-requests' => ['Voir les demandes de pause', 'Voir les demandes de pause'],

        // Pauses des agents
        'create-leaves' => ['Créer une pause', 'Ajouter une pause à un agent'],
        // Ajoutée le 2026-11-23, à l'administrateur seul (par calcul) : saisir une pause
        // passée réécrit l'historique de l'agent et les jours comptabilisés des fiches.
        'create-historical-leaves' => ['Saisir une pause passée', 'Enregistrer une pause déjà terminée d\'un agent'],
        'delete-leaves' => ['Révoquer une pause', 'Révoquer une pause d\'un agent'],
        // Ajoutée le 2026-09-22. Le quatuor view/create/edit/delete existe pour dix
        // autres domaines ; les pauses n'en avaient que trois, si bien que clôturer ou
        // corriger une pause n'avait aucune permission à porter. Les routes Blade
        // correspondantes n'en exigent d'ailleurs aucune — seulement `profil:admin`.
        'edit-leaves' => ['Modifier une pause', 'Clôturer ou corriger une pause'],
        'view-leaves' => ['Voir les pauses', 'Voir les pauses des agents'],

        // Propriétaires, vus de l'administration
        // Ajoutées le 2026-09-25. Les routes Blade `/admin/owners` n'exigeaient AUCUNE
        // permission — seulement `profil:admin` —, faute d'en avoir une à porter.
        // ⚠️ `view-owners` commence par `view-own`, mais pas par le préfixe
        // `view-own-` des permissions à portée propriétaire : l'admin la reçoit bien.
        'create-owners' => ['Créer un propriétaire', 'Créer un compte propriétaire'],
        'delete-owners' => ['Supprimer un propriétaire', 'Supprimer un compte propriétaire'],
        'edit-owners' => ['Modifier un propriétaire', 'Modifier un propriétaire, ses véhicules et leurs contrats'],
        'view-owners' => ['Voir les propriétaires', 'Voir les propriétaires et leurs véhicules'],

        // Propriétaire — ses contrats
        'view-own-contracts' => ['Voir ses contrats', 'Voir ses contrats véhicule'],

        // Propriétaire — ses pauses
        'view-own-leaves' => ['Voir les pauses véhicule', 'Voir les pauses liées à ses véhicules'],

        // Propriétaire — ses paiements
        'view-own-payments' => ['Voir ses paiements', 'Voir les paiements liés à ses véhicules'],

        // Propriétaire — ses véhicules
        'view-own-vehicles' => ['Voir ses véhicules', 'Voir les véhicules du propriétaire'],

        // Paiements
        // `manage-payments` retirée le 2026-09-26 (P2), découpée en edit/delete-payments.
        'create-payments' => ['Créer un paiement', 'Créer un paiement'],
        'delete-payments' => ['Supprimer un paiement', 'Supprimer un paiement en attente'],
        'purge-payments' => ['Vider les paiements annulés', 'Supprimer définitivement les paiements de contrat annulés'],
        'edit-payments' => ['Modifier un paiement', 'Modifier, valider ou annuler un paiement'],
        // Les versements au propriétaire (2026-10-22) : le comptable, rôle Utilisateur.
        'view-disbursements' => ['Voir les versements', 'Voir les versements faits aux propriétaires'],
        'create-disbursements' => ['Enregistrer un versement', 'Enregistrer un versement à un propriétaire'],
        'edit-disbursements' => ['Corriger ou annuler un versement', 'Corriger ou annuler un versement à un propriétaire'],
        'view-payments' => ['Voir les paiements', 'Voir les paiements'],

        // Permissions
        // `create-`, `edit-` et `delete-permissions` retirées le 2026-09-26 (U2) : le
        // catalogue se lit à l'écran et ne s'y écrit plus. Une permission n'a de sens que
        // si le code la vérifie — elle naît ici.
        'view-permissions' => ['Voir les permissions', 'Voir la liste des permissions'],

        // Tarifs : `create-`, `edit-`, `manage-` et `view-pricing` retirées le 2026-09-27
        // avec la section « Tarifs », qui gérait des tarifs par zones que rien ne lisait.
        // Aucune route ne les exigeait — pas même celles de la section.

        // Codes promo
        'create-promo-codes' => ['Créer un code promo', 'Créer un code promo'],
        'delete-promo-codes' => ['Supprimer un code promo', 'Supprimer un code promo'],
        'edit-promo-codes' => ['Modifier un code promo', 'Modifier un code promo'],
        'view-promo-codes' => ['Voir les codes promo', 'Voir la liste des codes promo'],

        // Rapports
        'export-reports' => ['Exporter les rapports', 'Exporter les rapports'],
        'view-reports' => ['Voir les rapports', 'Voir les rapports'],

        // Rôles
        'create-roles' => ['Créer un rôle', 'Créer un nouveau rôle'],
        'delete-roles' => ['Supprimer un rôle', 'Supprimer un rôle'],
        'edit-roles' => ['Modifier un rôle', 'Modifier un rôle existant'],
        'view-roles' => ['Voir les rôles', 'Voir la liste des rôles'],

        // Réglages
        'manage-settings' => ['Gérer les paramètres', 'Gérer les paramètres'],

        // Avis
        'moderate-testimonials' => ['Modérer les avis', 'Modérer les avis'],
        'view-testimonials' => ['Voir les avis', 'Voir les avis'],

        // Utilisateurs
        'create-users' => ['Créer un utilisateur', 'Créer un utilisateur'],
        'delete-users' => ['Supprimer un utilisateur', 'Supprimer un utilisateur'],
        'edit-users' => ['Modifier un utilisateur', 'Modifier un utilisateur'],
        'view-users' => ['Voir les utilisateurs', 'Voir les utilisateurs'],

        // Pauses véhicule
        // `manage-vehicle-pauses` a quitté le catalogue le 2026-10-21 : l'état d'un véhicule
        // découle des pauses agent et du départ, plus aucune pause véhicule ne se pose à la main.

        // Véhicules
        'create-vehicles' => ['Créer un véhicule', 'Créer un véhicule'],
        'delete-vehicles' => ['Supprimer un véhicule', 'Supprimer un véhicule'],
        'edit-vehicles' => ['Modifier un véhicule', 'Modifier un véhicule'],
        'view-vehicles' => ['Voir les véhicules', 'Voir tous les véhicules'],

        // Zones
        'create-zones' => ['Créer une zone', 'Créer une zone'],
        'edit-zones' => ['Modifier une zone', 'Modifier une zone'],
        'manage-zones' => ['Gérer les zones', 'Gérer les zones'],
        'view-zones' => ['Voir les zones', 'Voir les zones'],
    ];

    /** Rôles de référence. Le nom technique est stable : du code en dépend. */
    private const ROLES = [
        'admin' => [
            'label' => 'Administrateur',
            'description' => 'Accès complet à toutes les fonctionnalités du système',
            // Calculé : toutes les permissions SAUF les `view-own-*`, à portée
            // propriétaire et sans objet pour un administrateur. Calculé et non
            // listé, pour qu'une permission ajoutée plus tard lui revienne d'office.
            'permissions' => self::TOUTES_SAUF_PROPRIETAIRE,
        ],
        'utilisateur' => [
            'label' => 'Utilisateur',
            'description' => 'Accès aux fonctionnalités de lectures',
            'permissions' => [
                'approve-leave-requests',
                'create-bookings',
                'create-circuits',
                // Contrats ouverts le 2026-09-26 comme les véhicules : voir, créer,
                // modifier — la suppression reste à l'administrateur.
                'create-contracts',
                'create-drivers',
                'create-leaves',
                'create-owners',
                'create-payments',
                'create-promo-codes',
                'create-vehicles',
                'create-zones',
                'delete-leaves',
                // Ajoutée le 2026-10-13 : rédiger et suivre les communiqués, pas les envoyer.
                'draft-announcements',
                'edit-bookings',
                'edit-circuits',
                'edit-contracts',
                'edit-drivers',
                'edit-leaves',
                'edit-owners',
                'edit-promo-codes',
                'edit-vehicles',
                'edit-zones',
                'export-drivers',
                'export-reports',
                'import-drivers',
                'manage-bookings',
                // Paiements ouverts le 2026-09-26 comme les contrats : voir, créer, modifier,
                // valider et annuler — la suppression reste à l'administrateur.
                'edit-payments',
                'view-disbursements',
                'create-disbursements',
                'edit-disbursements',
                'manage-settings',
                'manage-zones',
                'moderate-testimonials',
                'reject-leave-requests',
                'view-bookings',
                'view-circuits',
                'view-commissions',
                'view-contracts',
                'view-dashboard',
                'view-drivers',
                'view-leave-requests',
                'view-leaves',
                // Ajoutées le 2026-09-25 : l'utilisateur voit, CRÉE et MODIFIE les
                // propriétaires (identité, véhicules, contrats) — à la demande. Il ne les
                // supprime pas.
                'view-owners',
                'view-payments',
                'view-promo-codes',
                // Fiches ouvertes le 2026-10-02 : consulter, préparer, valider et envoyer —
                // annuler et vider restent à l'administrateur.
                'view-remuneration-statements',
                'edit-remuneration-statements',
                'validate-remuneration-statements',
                'view-reports',
                'view-testimonials',
                'view-users',
                // Véhicules ouverts le 2026-09-25 comme les propriétaires : voir, créer,
                // modifier — pas supprimer.
                'view-vehicles',
                'view-zones',
            ],
        ],
        'driver' => [
            'label' => 'Agent',
            'description' => 'Accès aux fonctionnalités liées aux réservations et aux trajets',
            'permissions' => [
                'create-bookings',
                // Ajoutée le 2026-09-18 : l'agent a un tableau de bord, en Blade comme
                // dans le front Nuxt, mais le rôle ne portait pas la permission qui le
                // désigne. La navigation du front se construisant sur les permissions
                // EFFECTIVES, l'entrée « Tableau de bord » était filtrée et l'agent
                // n'avait aucun lien vers son propre écran d'accueil.
                //
                // N'ouvre rien d'indu : /admin/dashboard et /client/dashboard portent
                // aussi `profil:admin` et `profil:client`.
                'view-dashboard',
                'edit-bookings',
                'view-bookings',
                'view-payments',
                'view-testimonials',
                'view-zones',
            ],
        ],
        'proprietaire' => [
            'label' => 'Propriétaire',
            'description' => 'Propriétaire de véhicule',
            'permissions' => [
                'view-dashboard',
                'view-own-contracts',
                'view-own-leaves',
                'view-own-payments',
                'view-own-vehicles',
            ],
        ],
        'client' => [
            'label' => 'Client',
            'description' => 'Accès aux fonctionnalités liées aux réservations',
            'permissions' => [
                'create-bookings',
                // Ajoutée le 2026-09-21, même défaut que `driver` le 2026-09-18 et même
                // cause : `/client/dashboard` est gardé par `permission:view-dashboard`,
                // et le rôle ne la portait pas. Le client ne pouvait donc pas ouvrir son
                // propre écran d'accueil — et côté front Nuxt, la navigation se
                // construisant sur les permissions EFFECTIVES, l'entrée disparaissait du
                // menu au lieu de mener à un refus : rien n'indiquait le manque.
                //
                // N'ouvre rien d'indu : /admin/dashboard et /driver/dashboard portent
                // aussi leur propre `profil:`.
                'view-dashboard',
                'edit-bookings',
                'view-bookings',
                'view-payments',
                'view-zones',
            ],
        ],
    ];

    /**
     * Les noms techniques du catalogue de référence. L'écran des rôles n'offre que
     * ceux-là : une ligne hors référence est un reliquat qu'aucun code ne vérifie.
     *
     * @return list<string>
     */
    public static function permissionNames(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    /**
     * Les rôles de référence, en LECTURE SEULE à l'écran : `syncPermissions` effacerait
     * au déploiement suivant toute modification qu'on leur apporterait.
     *
     * @return list<string>
     */
    public static function roleNames(): array
    {
        return array_keys(self::ROLES);
    }

    public function run(): void
    {
        app()['cache']->forget('spatie.permission.cache');

        $this->seedPermissions();
        $this->seedRoles();

        app()['cache']->forget('spatie.permission.cache');
    }

    private function seedPermissions(): void
    {
        $crees = 0;
        $misAJour = 0;

        foreach (self::PERMISSIONS as $name => [$label, $description]) {
            $permission = Permission::query()->where('name', $name)->first();

            if ($permission === null) {
                Permission::query()->create([
                    'name' => $name,
                    'label' => $label,
                    'description' => $description,
                    'guard_name' => 'web',
                ]);
                $crees++;

                continue;
            }

            // updateOrCreate et non firstOrCreate : c'est ce qui fait converger les
            // libellés entre environnements, et l'absence de cette mise à jour est
            // l'une des deux racines de la dérive que ce fichier corrige.
            if ($permission->label !== $label || $permission->description !== $description) {
                $permission->update(['label' => $label, 'description' => $description]);
                $misAJour++;
            }
        }

        $this->command?->info(sprintf(
            'Permissions : %d de référence, %d créées, %d libellés corrigés.',
            count(self::PERMISSIONS),
            $crees,
            $misAJour,
        ));

        $inconnues = Permission::query()
            ->whereNotIn('name', array_keys(self::PERMISSIONS))
            ->pluck('name');

        if ($inconnues->isNotEmpty()) {
            // Signalées et non supprimées : une permission hors référence peut être
            // une addition légitime qu'il faut remonter ici, ou un reliquat. Le
            // seeder ne tranche pas à la place d'un humain.
            $this->command?->warn(
                'Permissions en base hors référence, à examiner : ' . $inconnues->implode(', ')
            );
        }
    }

    private function seedRoles(): void
    {
        foreach (self::ROLES as $name => $definition) {
            $role = Role::query()->where('name', $name)->first();

            if ($role === null) {
                $role = Role::query()->create([
                    'name' => $name,
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'guard_name' => 'web',
                ]);
            } elseif ($role->label !== $definition['label'] || $role->description !== $definition['description']) {
                $role->update([
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                ]);
            }

            $role->syncPermissions($this->permissionsPour($definition['permissions']));

            $this->command?->info(sprintf(
                '  %-14s %-16s %2d permissions',
                $name,
                $definition['label'],
                $role->permissions()->count(),
            ));
        }
    }

    /** @param  list<string>  $demandees */
    private function permissionsPour(array $demandees): array
    {
        if ($demandees === self::TOUTES_SAUF_PROPRIETAIRE) {
            return array_values(array_filter(
                array_keys(self::PERMISSIONS),
                fn(string $name) => ! str_starts_with($name, self::PREFIXE_PROPRIETAIRE),
            ));
        }

        return $demandees;
    }
}
