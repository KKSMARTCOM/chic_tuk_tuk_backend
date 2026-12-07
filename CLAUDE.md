# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

ChicTukTuk — plateforme de réservation de courses (tuk-tuk) avec gestion de chauffeurs, véhicules,
contrats et propriétaires.

Ce dépôt est le **backend** (`api.chictuktuk.com`, `api-staging` sur staging) : **l'API v1
et rien d'autre** depuis le 2026-09-27 — plus de vue, plus de route web, plus d'assets.
Les fronts Nuxt vivent dans leurs propres dépôts — `landing` (vitrine + réservation
publique, `chictuktuk.com` / `staging.chictuktuk.com`) et `client` (les quatre espaces
authentifiés, `app.chictuktuk.com` / `app-staging.chictuktuk.com`). Le seul lien entre
eux est l'API : un changement de contrat se livre **ici d'abord**, et de façon
rétrocompatible, puisque l'ancien front continue d'appeler la nouvelle API le temps de
son propre déploiement.

⚠️ **La branche `prod` porte encore l'application Blade complète** (services, contrôleurs,
vues). Un correctif de production s'y écrit dans le code Blade ; il ne se reporte plus
sur `staging` par cherry-pick, mais à la main, dans l'action de domaine correspondante.

## Commandes

```bash
# Setup
composer install
cp .env.example .env && php artisan key:generate

# Développement (serveur + queue + logs)
composer run dev
# ou : php artisan serve

# Tests (PHPUnit — pas de Pest)
php artisan test
php artisan test --filter=NomDuTest
vendor/bin/phpunit tests/Feature/CheminDuTest.php

# Lint / format PHP (Laravel Pint, config par défaut — pas de pint.json)
vendor/bin/pint
vendor/bin/pint --test   # dry-run

# Migrations
php artisan migrate
php artisan migrate:fresh --seed

# Commandes métier (cf. section "Commandes artisan" plus bas)
php artisan app:expire-bookings
php artisan app:process-recurring-bookings
php artisan app:generate-daily
php artisan app:activate-leave-pauses
php artisan app:generate-remuneration-statements --month=2026-10
php artisan app:regenerate-remuneration-pdfs  # --dry-run : refait les PDF des fiches validées
php artisan app:purge-remuneration-pdfs      # chaque nuit à 3 h : PDF de plus d'un an
php artisan app:audit-contract-payments      # lecture seule, avant une reconstitution
```

Les tests tournent sur une base PostgreSQL **dédiée** (`chic_tuktuk_db_test`, réglée dans
`phpunit.xml`) : SQLite n'est pas utilisable, les migrations et requêtes du projet étant
spécifiques à PostgreSQL. Création : `createdb -U postgres chic_tuktuk_db_test`.

⚠️ **Le dépôt n'a jamais été formaté par Laravel Pint** : `vendor/bin/pint --test` échoue
sur plus de 130 fichiers existants. Toujours lui passer explicitement les fichiers
nouvellement créés — un `vendor/bin/pint` sans argument, ou appliqué à un fichier
préexistant, produit un diff massif sans rapport avec la livraison en cours.

## Types TypeScript générés depuis les classes `Data`

Les types des fronts ne s'écrivent plus à la main : `php artisan typescript:transform`
lit toutes les classes laravel-data et les énumérateurs, et écrit
`resources/types/generated.d.ts`, **commité**. Les dépôts `client` et `landing` le copient
par `npm run types:sync`, chacun de son côté.

⚠️ **Après toute modification d'une classe `Data` ou d'un énumérateur, régénérer.**
`tests/Feature/GeneratedTypeScriptTypesTest.php` compare le fichier commité à une
génération fraîche : l'oubli fait échouer la suite, c'est voulu.

- Un champ `string` qui ne prend qu'une liste de valeurs s'annote, sinon le front ne voit
  qu'un `string` : `#[TypeScriptType(BookingStatus::class)]` quand un énumérateur existe,
  `#[LiteralTypeScriptType("'a' | 'b'")]` sinon.
- ⚠️ **L'annotation remplace le type entier, nullabilité comprise** : sur un `?string`,
  écrire `#[TypeScriptType('?'.WeekDays::class)]`, sinon le champ sort non nul.
- ⚠️ **Pas de forme de tableau** (`array{id: string, …}`) dans un `@var` : la version de
  `type-resolver` requise par le transformateur ne sait pas la lire, et la génération
  échoue sur « Unexpected token ». Écrire une petite classe `Data` à la place.
- `spatie/laravel-typescript-transformer` est en **v2**, parce que laravel-data n'embarque
  de transformateur que pour elle — d'où `phpdocumentor/reflection-docblock` ^5.3 et
  `type-resolver` ^1.7 épinglés en `require-dev`. Ne pas les remonter en 6.x / 2.x tant
  que laravel-data ne gère pas la v3 du transformateur.

## Vocabulaire : « pause », jamais « congé »

Une absence d'agent s'appelle une **pause**, dans tout ce qui se lit — libellés,
titres, menus, messages d'erreur, notifications, commentaires. Jamais « congé » ni
« congés », y compris dans les tournures où le mot semblerait naturel : on écrit « solde
de pauses », « gestion des pauses ».

Le **code**, lui, reste sur son vocabulaire anglais `leave` — `LeaveRequest`,
`leave_days_used`, `view-leaves`, `/admin/leaves`, `LEAVE_NOT_DELETABLE`. Ces noms
traversent la base, les permissions Spatie, les routes et les codes d'erreur : les
renommer casserait plus que cela ne clarifierait. La consigne porte sur le mot FRANÇAIS
montré aux humains.

Deux choses portent le mot « pause » et ne sont pas la même : la **pause agent**
(`LeaveRequest`, une absence) et la **pause véhicule** (`VehiclePause`, un tricycle
immobilisé). Quand les deux apparaissent ensemble, les nommer en entier.

## Nommage : identifiants en anglais, commentaires en français

Les **identifiants** — variables, fonctions, méthodes, classes, propriétés, paramètres,
constantes — s'écrivent en **anglais**. Les **commentaires** et les docblocks restent en
**français**, comme les libellés affichés aux utilisateurs.

C'est la convention du projet, posée le 2026-09-22. Une partie du code antérieur porte
encore des noms français ; ne pas s'en servir comme précédent. Les renommer quand on
touche un fichier pour une autre raison est bienvenu ; une campagne transverse se décide
avec le mainteneur.

## Stack technique

- PHP 8.4 depuis le 2026-12-04 (image php:8.4-fpm-alpine), Laravel 12 depuis le 2026-09-29 (bootstrap/app.php, pas de Kernel.php), **API seule**
- PostgreSQL
- Laravel Sanctum : jetons Bearer uniquement (aucune session, aucun cookie)
- Spatie Permission (rôles + permissions, guard `web`) et spatie/laravel-data
- Firebase FCM (notifications push, `App\Domains\Notification\Application\PushSender`)

## Architecture auth

- Un seul modèle `User` avec colonne `profil` : `admin`, `client`, `driver`, `owner`
- Connexion par `POST /api/v1/auth/login` : un jeton Sanctum nommé `api`, portant le profil
  comme ability. Chaque espace est gardé par `abilities:<profil>`, puis par une
  permission Spatie par route (`permission:xxx` → `CheckPermission`).
- ⚠️ **Un invité reçoit 401 JSON, jamais une redirection** : `redirectGuestsTo(null)` dans
  `bootstrap/app.php`, et `CheckPermission` lève `AuthenticationException`. Il n'existe
  plus de route `login` ; sans ces deux gardes, une 401 devenait une 500
  (`ApiOnlyTest`).
- Toute erreur est rendue en JSON par `ApiExceptionRenderer`, requête `Accept: json` ou non.
- Verrou compte : 5 tentatives → locked_until en base (5 min)

## Modèles principaux

### User, Role, Permission

Domaine Identity : voir `app/Domains/Identity/CARTE.md` (profils, rôles de référence,
seeder source de vérité, `lecteur`/`utilisateur` qui n'est pas en lecture seule).

### Booking

Voir `app/Domains/Booking/CARTE.md` (colonnes, accesseurs, `isVisibleToDriver`).

### Driver

- Relations : driverContracts(), activeDriverContract(), currentVehicle()
- Colonnes : failed_login_attempts, locked_until, last_failed_login (sur User)

### Vehicle

- Relations : owner(), vehicleContracts(), activeVehicleContract(),
  driverContracts(), activeDriverContract(), pauses(), activePause()
- Méthode : isOnPause(), total_pause_days (accessor)

### VehicleContract

- Colonnes : total_amount, monthly_payment, contract_months,
  unlimited_internet, spotify_premium, manager_remuneration,
  daily_amount, daily_tax (figés à la création, voir « Les réglages »),
  status (active/completed/cancelled)
- Accessors : total_paid, remaining_amount, surplus, progress_percentage, daily_net_amount

### DriverContract

- Relations : driver(), vehicle(), vehicleContract(), leaveRequests(), payments(), vehiclePauses()
- Accessors : months_elapsed, accrued_leave_days, used_leave_days, available_leave_days, total_paid
- Méthode : isActive()

### VehiclePause

- reason_type : agent_leave | agent_change | technical | accident | legal | other
- is_auto : true si créée automatiquement par pause agent

### Payment

Voir `app/Domains/Finance/CARTE.md`.

### LeaveRequest

- Colonnes : driver_id, driver_contract_id, dates (array), rejection_reason,
  status (pending/ongoing/completed/rejected — « approved » a été retiré par la migration
  2026_08_12_220013 : une demande acceptée passe directement à `ongoing`)

## Logique booking — points critiques

Voir `app/Domains/Booking/CARTE.md` : courses simples, abonnements, acceptation, annulation, courses
disponibles et courses d'un agent.

## La logique métier vit dans `app/Domains`

`app/Services` n'existe plus depuis le 2026-09-27 : ses méthodes vivantes ont été
**déplacées sans réécriture** dans les domaines, celles que seul le Blade appelait ont
disparu avec lui. Trois formes :

- une **action** `final class … { __invoke() }` dans `Application/Actions`, pour une
  écriture ou une requête (le cas courant) ;
- une classe de **règles** sans effet de bord dans `Domain/` (`BookingLifecycle`,
  `PriceCalculator`, `VehicleContractRules`, `DriverContractRules`,
  `VehicleAssignmentRules`, `LeaveBalance`) ;
- un **adaptateur** d'infrastructure quand il le faut (`PushSender` pour FCM,
  `MeasureRouteDistance` pour OpenRouteService).

Ce que plusieurs actions partagent devient une action à part, injectée par constructeur
(`ClaimVehicleForOwner`, `SaveVehicleAttributes`, `ClosePause`, `CancelPause`,
`CreateAgentLeavePause`, `CheckPaymentData`, `CreateRenewalContract`,
`ComputeDriverSubscriptionRevenue`…). Le prix vient des réglages `PricingSettings`
appliqués à la distance (`PriceCalculator`), et de rien d'autre.

## API v1

Trois applications séparées : `landing` (Nuxt, chictuktuk.com), `client` (Nuxt,
app.chictuktuk.com) et ce backend, qui n'est plus qu'une API (api.chictuktuk.com).
Authentification par **token Bearer** Sanctum, pas de cookie stateful.

Conventions du nouveau code — ne pas réintroduire les anciennes :

- **Pas de FormRequest ni de JsonResource.** Une classe `Data` (spatie/laravel-data)
  porte à la fois les règles de validation en entrée et la sérialisation en sortie.
  Base commune : `App\Shared\Data\BaseData` (mapping snake_case dans les deux sens).
- **Découpage DDD** sous `app/Domains/{Contexte}/` : `Domain/` (modèles, Enums, règles),
  `Application/` (Data, Actions, Queries), `Presentation/Api/V1/`. Contextes retenus :
  Booking, Identity, Fleet, Workforce, Finance, Notification, Content.
- **Enums plutôt que `app/Consts`** pour les valeurs contraintes. Leurs valeurs reflètent
  les contraintes CHECK PostgreSQL — les modifier impose une migration de données.
- **Morph map obligatoire** (`AppServiceProvider::MORPH_MAP`) : la base stocke des alias
  (`user`, `booking`…) et non des FQCN, pour que les classes puissent être déplacées sans
  invalider rôles, permissions et tokens Sanctum.
- **Erreurs JSON** normalisées par `App\Shared\Http\ApiExceptionRenderer`
  (`{message, code, errors?}`), pour toute requête.
- **Erreurs métier : on lève.** `ValidationException` donne un 422 avec ses `errors` ;
  `App\Shared\Http\ApiException` porte un statut, un code et des champs choisis
  (par ex. `ACCOUNT_LOCKED` avec `retry_after`, `PROFIL_AMBIGUOUS` avec `profils`).
- **Échecs imprévus : la garde partagée `GuardsInternalFailures`** (`app/Shared/Http`,
  2026-12). Chaque méthode de contrôleur passe par `$this->guard($request, $what, $message,
  $code, fn () => …)` : le rendu branché dans `bootstrap/app.php` ne sert que de dernier
  recours, la garde journalise avec son contexte et rend un **code propre à l'opération**
  (`LOGIN_FAILED`, `ADMIN_USERS_FAILED`…) plutôt qu'un `SERVER_ERROR` générique.

  Ses trois règles, écrites une fois dans le trait :

  1. ⚠️ **`ValidationException`, `ApiException` et `ModelNotFoundException` sont relancées
     intactes** — sans quoi un refus d'identifiants (422) ou un verrou de compte (423)
     deviendrait un 500.
  2. Elle attrape **`\Throwable`**, pas `\Exception` : les `\Error` (TypeError…) n'héritent
     pas d'`Exception`.
  3. Le message de l'exception va **au journal seulement** : il contient souvent un
     fragment SQL ou un chemin de fichier.

  La panne devient `InternalFailure` (`ShouldntReport` : journalisée une seule fois), rendue
  en `500 {message, code}` — elle est LEVÉE, pour qu'une méthode puisse déclarer sa `Data` en
  type de retour. `GuardsInternalFailuresTest` et `InternalFailureTest` la verrouillent.
  ⚠️ Les domaines pas encore rangés gardent leurs `try/catch` écrits à la main, aux mêmes
  règles. Exceptions voulues : `AuthController::login` (son `catch` trace les refus) et
  `PasswordController::forgot`, qui journalise **sans renvoyer d'erreur** — toute réponse
  distinguable rouvrirait l'énumération des comptes.
- Les traces ne fuitent jamais quand `APP_DEBUG` est à `false`
  (`tests/Feature/Identity/ErrorHandlingTest.php`).
- **Endpoints publics** (`routes/api/v1/public.php`) : throttlés, sans champ de prix en
  entrée — le tarif est toujours recalculé côté serveur.

**Les listes de l'administration sont paginées et triées par l'API** (2026-09-28), sur une
seule convention, celle de `spatie/laravel-query-builder` :
`?filter[status]=pending&sort=-created_at&page=2&per_page=25`. Le socle est
`App\Shared\Http\ListQuery` : `build()` déclare filtres et tris autorisés, `paginate()`
découpe (25 par défaut, 100 au plus) et départage les ex aequo par la clé primaire. La
réponse garde son tableau (`payments`, `owners`…) et gagne `pagination` (`PaginationData`,
quatre compteurs) ; les compteurs et les listes de filtres portent toujours sur tout
l'ensemble, pas sur la page. Les réservations gardent leur enveloppe (`data` + compteurs
à plat).

- ⚠️ **Un tri ou un filtre hors liste blanche est un 400 `INVALID_LIST_QUERY`**, converti
  dans `ListQuery::build()` : le `guard()` des contrôleurs ne relance intactes que les
  `ApiException`, et en ferait sinon un 500.
- ⚠️ **Filtrer par `ListQuery::exact()`, `boolean()` et `search()`, jamais par
  `AllowedFilter` nu.** Le paquet applique `filter[x]=` tel quel (`where x = ''`, une
  erreur SQL sur un `uuid`) et découpe toute valeur sur la virgule (« Cotonou, Akpakpa »
  devient deux termes). `boolean()` lit `1`/`0`/`true`/`false` sans `->ignore('')`, que
  le paquet compare sans rigueur (`false == ''`).
- Les colonnes calculées se trient par `AllowedSort::callback` et une sous-requête (le
  véhicule actuel d'un agent, le client d'une réservation).
- **La liste des pauses** trie des soldes CALCULÉS en PHP : `ListDriverLeaveSummaries`
  suit la même convention à la main, trie toute la liste filtrée puis découpe, et rend les
  durées de contrat du filtre et le total des demandes en attente, calculés sur tous les
  agents.

Routes existantes : `GET /api/v1/health`, `GET /api/v1/public/pricing/quote`,
`GET /api/v1/public/places`, `POST /api/v1/public/bookings`, et l'authentification : `POST /api/v1/auth/login`,
`POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `POST /api/v1/auth/password`,
`POST /api/v1/auth/password/forgot`, `POST /api/v1/auth/password/reset`.

**Espace propriétaire** (`routes/api/v1/owner.php`) : des lectures seulement, sous
`['token.fresh', 'auth:sanctum', 'abilities:owner']` + `permission:view-own-*`.

**Espace administration** (`routes/api/v1/admin.php`), sous
`['token.fresh', 'auth:sanctum', 'abilities:admin']` + une permission par route :
`GET /admin/dashboard` (`view-dashboard`), `GET /admin/leaves` et
`GET /admin/leaves/{driver}` (`view-leaves`), `GET /admin/leave-requests`
(`view-leave-requests`).

**Les propriétaires** (`/admin/owners*`, domaine `Fleet`) — liste, fiche, véhicules
disponibles, création, édition, statut, mot de passe, suppression. ⚠️ Le Blade
`/admin/owners` n'exigeait AUCUNE permission : **`view-owners`, `create-owners`,
`edit-owners` et `delete-owners` ont été ajoutées au catalogue le 2026-09-25** —
`admin` les reçoit par calcul, `utilisateur` reçoit toutes sauf `delete-owners`. **Rejouer le
seeder après déploiement.** Les écritures passent par `OwnerService` et `UserService`,
partagés avec le Blade. Trois règles décidées le même jour :

- ⚠️ **Rattacher un véhicule qui a déjà un propriétaire est un TRANSFERT à confirmer**
  (`confirm_transfer`), à la création comme à l'édition. Sans confirmation :
  `409 VEHICLE_TRANSFER_UNCONFIRMED`, avec `current_owner_name`. Un véhicule sous contrat
  propriétaire-véhicule en cours ne se transfère jamais (`VEHICLE_UNDER_CONTRACT`). Le
  Blade transférait en silence à la création ; n'envoyant jamais la confirmation, il
  refuse désormais dans les deux écrans.
- ⚠️ **Un propriétaire qui a un véhicule ou un contrat véhicule, même terminé, ne se
  supprime pas** (`OWNER_NOT_DELETABLE`, dans `UserService::delete()`). Les clés
  étrangères sont en cascade : la suppression effaçait ses véhicules et tout leur
  historique.
- Un véhicule conduit par un agent (contrat agent actif) est en lecture seule sur la
  fiche : `OwnerService::update()` ignore ce qu'on lui envoie pour lui.

**Le dossier d'un propriétaire** (2026-11-04, spec `docs/specs/2026-11-04-dossier-proprietaire-design.md`) :
`GET /admin/owners/{owner}/dossier` (`view-owners`, `ShowOwnerDossier`) rend en un appel ses chiffres
(`BuildDisbursementSummary` sur tous ses contrats, `null` sans `view-disbursements` ; reste à percevoir des contrats en attente et en cours),
ses véhicules avec l'état de l'espace propriétaire (`OwnerVehicleSummaryData::ownerState`, plus
`no_contract` et `inactive`) et leurs contrats, puis — `null` sans leur permission — ses 5 dernières fiches,
10 derniers versements, 10 derniers paiements qui lui reviennent (`forOwner`) et 5 dernières lignes du
journal. `GET /admin/owners/{owner}` reste celui du formulaire. La liste des paiements accepte
`filter[owner_id]` (même règle que `total_paid`) ; les lignes de fiches portent `owner_id`, `vehicle_id`,
`vehicle_contract_id`, le détail `owner_id`, et la liste des véhicules l'`id` du contrat.

**Les véhicules et leurs pauses** (`/admin/vehicles*`, domaine `Fleet`) — liste, fiche,
création, modification, suppression. ⚠️ Statut et pauses véhicule ne s'écrivent plus à la main
depuis le 2026-10-21 (voir « L'état d'un véhicule et de son agent ») : les règles ci-dessous sur
les pauses manuelles ne valent plus que pour l'historique. Décidé le 2026-09-25 :

- ⚠️ **Un véhicule qui a un contrat, véhicule ou agent, même terminé, ne se supprime pas**
  (`VEHICLE_NOT_DELETABLE`, `VehicleService::delete()`) : la cascade effaçait tout son
  historique. Seul un agent actif l'empêchait.
- ⚠️ **Seule une pause MANUELLE s'annule** (`cancelManualPause()`,
  `VEHICLE_PAUSE_AUTOMATIC` sinon) ; une pause automatique suit la pause de l'agent.
- Une pause ne désactive le véhicule que si elle couvre aujourd'hui, comme les pauses
  automatiques. Avant, une pause posée avec une date de fin passée le laissait inactif
  pour de bon — `activePause` ne voit que les pauses sans date de fin.
- Les routes Blade de la ressource `vehicles` ont chacune leur permission ; elles
  n'exigeaient que `view-vehicles`, écritures comprises.

`GET /admin/vehicle-contracts/defaults` sert les durées proposées, leur montant total et
les trois charges par défaut, tirés des réglages (`vehicle_contract_terms`,
`vehicle_contract_charge_defaults`). Le front ne les recopie plus.

**Les contrats propriétaire-véhicule** — affichés « **Contrats propriétaires** » dans
l'administration depuis le 2026-10-05 (menu, écrans, messages de l'API, libellés du journal ;
les noms techniques `vehicle-contracts`, `VehicleContract` ne changent pas, et les lignes déjà
écrites du journal gardent leur phrase) — (`/admin/vehicle-contracts*`, domaine `Fleet`, F3)
— liste, fiche, création (depuis la fiche d'un véhicule), modification, suppression, par
`VehicleContractService`, partagé avec le Blade. Décidé le 2026-09-26 :

- ⚠️ **`manage-contracts` est découpée en `view-contracts`, `create-contracts`,
  `edit-contracts` et `delete-contracts`**, pour l'API comme pour les routes Blade des
  contrats véhicule. `admin` les reçoit par calcul, `utilisateur` toutes sauf
  `delete-contracts`. `manage-contracts` a quitté le catalogue avec F4, les contrats
  agents étant passés aux mêmes quatre permissions. **Rejouer le seeder après
  déploiement.**
- ⚠️ **Un contrat actif, ou qui a un contrat agent, un paiement ou une pause véhicule,
  même terminé, ne se supprime pas** (`VEHICLE_CONTRACT_ACTIVE`,
  `VEHICLE_CONTRACT_NOT_DELETABLE`) : la cascade effaçait contrats agents et pauses, et
  détachait les paiements.
- ⚠️ **Supprimer un contrat ne touche plus au véhicule** : le Blade remettait
  `vehicles.owner_id` à null, même quand le véhicule avait changé de propriétaire depuis.
- **Un véhicule n'a jamais deux contrats actifs** (`VEHICLE_HAS_ACTIVE_CONTRACT`), à la
  création, à la réactivation comme au changement de véhicule ; et pas de contrat sur un
  véhicule sans propriétaire (`VEHICLE_HAS_NO_OWNER` — c'était une erreur 500).
- Un contrat dont le véhicule a un agent actif ne se modifie pas
  (`VEHICLE_CONTRACT_HAS_ACTIVE_DRIVER`, règle d'origine) ; la liste l'annonce par
  `is_editable`, et `is_deletable` fait de même pour la suppression.

Corrigés au passage : la modification effaçait la date de fin (le contrôleur lisait un
`end_date` jamais validé) ; la modale de création de la fiche véhicule ne demandait pas la
durée, et le contrat naissait sans montant journalier ; les paiements par mois de la fiche
additionnaient le brut de TOUS les paiements, annulés compris, là où le « Total payé »
ne compte que les paiements validés, en net.

**Les contrats agents** (`/admin/driver-contracts*`, domaine `Workforce`, F4) — liste,
fiche, modification, clôture, suppression, et les véhicules vers lesquels déplacer un
contrat (`assignable-vehicles`), par `DriverContractService`, partagé avec le Blade. Pas
de création : un contrat agent naît avec l'agent, depuis sa création ou son édition.
Terminer demande `edit-contracts`. Décidé le 2026-09-26 :

- ⚠️ **Un contrat qui a des pauses agent ou des paiements ne se modifie pas**
  (`DRIVER_CONTRACT_LOCKED`) — la règle n'était portée que par la vue Blade du dossier —
  **et ne se supprime pas** (`DRIVER_CONTRACT_NOT_DELETABLE`) : les clés passeraient à
  null, et ses pauses sortiraient du solde de l'agent, calculé contrat par contrat. Un
  contrat actif ne se supprime pas (`DRIVER_CONTRACT_ACTIVE`).
- ⚠️ **Changer de véhicule fait suivre le contrat véhicule** : `vehicle_contract_id`
  restait celui de l'ancien véhicule, et les paiements suivants partaient sur le mauvais
  contrat véhicule. Le nouveau véhicule doit en avoir un (`VEHICLE_WITHOUT_CONTRACT`).
  `validateVehicleAssignment()` lève désormais des `ApiException`
  (`VEHICLE_ALREADY_ASSIGNED`, `OWNER_HAS_NO_FREE_VEHICLE`) — la création et l'édition
  d'agent les enveloppent toujours dans leur propre code, sans changement visible.
- On ne termine qu'un contrat actif (`DRIVER_CONTRACT_NOT_ACTIVE`) : une seconde clôture
  créait une seconde pause véhicule automatique.
- ⚠️ **Les jours de pause de ces écrans viennent de `LeaveBalance`**, la formule de
  l'écran des pauses, qui expose aussi `accruedDays`. Les vues Blade des contrats agents
  lisent encore les accesseurs du modèle (`used_leave_days`, `accrued_leave_days`), une
  seconde formule qui compte une pause en cours en jours calendaires et ignore les
  demandes en attente : les deux chemins peuvent afficher des soldes différents jusqu'à
  la bascule.
- Le total payé et les paiements par mois ne comptent que les paiements `completed`, au
  montant `amount` payé par l'agent.

**Les commissions et les paiements** (`/admin/commissions*`, `/admin/payments*`) : voir `app/Domains/Finance/CARTE.md`.

**Les comptes administrateurs et les rôles** (`/admin/users*`, `/admin/roles*`,
`/admin/permissions`, domaine `Identity`) : voir `app/Domains/Identity/CARTE.md`.

⚠️ Les routes de pauses prennent l'identifiant de l'**AGENT** (`drivers.id`), là où le
Blade emploie celui de son **COMPTE** (`users.id`). Les deux sont des uuid et se
confondent sans rien casser de visible : les réponses portent `id` et `user_id`
explicitement.

⚠️ **`edit-leaves` a été ajoutée au catalogue le 2026-09-22.** Le quatuor
view/create/edit/delete existe pour dix domaines ; les pauses n'en avaient que trois, si
bien que clôturer ou corriger une pause n'avait aucune permission honnête à porter — les
routes Blade correspondantes n'en exigent d'ailleurs aucune. Accordée à `admin` (par
calcul) et à `utilisateur`. **Rejouer le seeder après déploiement.**

⚠️ **Saisir une pause PASSÉE a sa propre permission depuis le 2026-11-23** :
`create-historical-leaves` (`POST /admin/drivers/{driver}/leaves/historical`), à l'administrateur seul
(par calcul) ; l'Utilisateur garde `create-leaves`, la pause en cours. La corriger reste sous
`edit-leaves`. **Rejouer le seeder après déploiement.**

⚠️ **La liste des pauses montre AUSSI les anciens agents**, ceux qui ne sont pas allés au
bout de leur contrat — demandé le 2026-09-22. Le contrôleur Blade ne listait que les
agents sous contrat actif, et leur dossier devenait inconsultable dès leur départ. Le
point délicat n'est pas le filtre mais le CALCUL : leur solde est rapporté à leur DERNIER
contrat (`Driver::contratDeReference()`), faute de quoi la ligne n'afficherait que des
zéros. `App\Domains\Workforce\Domain\LeaveBalance` porte la formule, paramétrée par le
contrat, et sert les deux lectures — celle de l'agent (contrat actif, zéro sans contrat)
et celle de l'administration (contrat de référence). Une seule implémentation : deux
divergeraient, et c'est ce qui avait produit l'écran contradictoire du 2026-09-21.

⚠️ L'acquisition d'un ancien agent s'arrête à la date de FIN de son contrat. Sans cette
borne, quelqu'un parti il y a deux ans continuerait d'accumuler deux jours par mois.

**Les huit écritures de pauses** (approuver, refuser, clôturer, poser une pause en cours
ou historique, corriger l'une ou l'autre, supprimer) vivent dans
`app/Domains/Workforce/Application/Actions/`. ⚠️ `Admin\LeaveController` **DÉLÈGUE**
depuis le 2026-09-22, comme `BookingService` pour les courses : toute modification de
comportement se fait dans l'action, jamais dans le contrôleur, sous peine de recréer deux
implémentations divergentes. Les refus sont des `ApiException` portant les messages
d'origine mot pour mot ; le contrôleur les rend en flash, à l'identique.

⚠️ **Ce sont les EFFETS DE BORD qui se perdent en transposant**, parce qu'ils ne se voient
pas dans la réponse. Approuver crée une pause VÉHICULE et rend l'agent indisponible — mais
seulement si la pause commence aujourd'hui ou avant. Clôturer recompte les jours OUVRÉS
réellement pris, clôture la pause véhicule, et ne rend l'agent disponible que s'il ne lui
reste AUCUNE autre pause en cours. Corriger une pause en cours répercute la date sur la
pause véhicule — les laisser diverger est le défaut le plus coûteux de cet écran.

⚠️ **Une pause TERMINÉE ne se corrige et ne se supprime que si elle est d'origine
ADMINISTRATIVE** (`admin_historical`, `legacy`). Une pause terminée issue d'une demande
d'agent a été vécue : la réécrire ou l'effacer changerait un fait, pas une saisie.

⚠️ **Une pause EN COURS se supprime, quelle que soit son origine** — ajouté le
2026-09-22. Rien n'a encore été consommé. Avant cela, une pause posée par erreur n'avait
aucune issue : on ne pouvait que la « clôturer », ce qui enregistre des jours effectifs et
les consomme, gardant la trace d'une absence qui n'a pas eu lieu.

La suppression DÉFAIT les effets : la pause véhicule est **annulée** (`cancelPause`) et
non clôturée — la clôturer laisserait dans l'historique du propriétaire une
immobilisation fictive —, et l'agent redevient disponible. ⚠️ Pour une pause née d'une
demande d'agent, l'effacement emporte la demande : l'agent devra la redéposer.

⚠️ **La disponibilité se décide sur la DATE, pas sur le statut.** Une pause `ongoing`
dont le début est à venir ne bloque personne — `AddOngoingLeave` et `ApproveLeaveRequest`
laissent d'ailleurs l'agent disponible dans ce cas. `UpdateOngoingLeave` et `DeleteLeave`
suivent la même règle depuis le 2026-09-22 : `hasOngoingLeave()` ne suffit pas, il répond
oui pour une pause future. Et on ne libère jamais un agent qu'une AUTRE pause,
réellement commencée, retient.

⚠️ Le profil `admin` recouvre DEUX rôles très différents : `admin` (62 permissions) et
`utilisateur` — anciennement `lecteur`, libellé « Utilisateur » — qui en porte 41 dont 27
écritures. La garde route par route est ce qui les distingue : ne jamais s'appuyer sur
`profil:admin` seul pour protéger une écriture.

⚠️ La barre latérale Blade de l'admin n'est gardée que par `profil === 'admin'`, sans
aucun contrôle de permission : elle propose donc à un `utilisateur` des liens qu'il ne
peut pas ouvrir. La navigation du front Nuxt se construisant sur les permissions
EFFECTIVES, elle lui en montre moins — c'est voulu, un menu qui ne mène jamais à un refus.

⚠️ **Renommer un rôle dans le seeder ne le renomme PAS en base.** Spatie cherche les
rôles par leur nom : changer `'lecteur'` en `'utilisateur'` dans la référence a CRÉÉ un
second rôle, laissant l'ancien avec ses comptes et hors référence — donc jamais corrigé
par `syncPermissions`. Une migration
(`2026_09_21_180000_rename_role_lecteur_to_utilisateur`) déplace les comptes puis
supprime l'ancien. Le même piège vaudra pour tout renommage futur.

**Espace agent, sous-lot 3b** : `GET` et `POST /driver/leaves` (les pauses), et
`PATCH /auth/profile` (nom, téléphone, adresse — l'e-mail et la photo en sont exclus).

⚠️ Les routes de pauses ne portent **aucune** `permission:`, et c'est délibéré :
`view-leaves` et `create-leaves` sont les permissions d'ADMINISTRATION des pauses de tous
les agents, portées par `lecteur` et `admin`. En réutiliser une ici mêlerait « voir mes
pauses » et « gérer celles des autres ». `abilities:driver` garde l'espace, et la portée
vient de `Auth::user()->driver`.

⚠️ Les quatre refus de `DriverLeaveController::store()` étaient des
`redirect()->back()->with('error')`, donc invisibles pour une API. `RequestLeave` les
lève en `ApiException` — `LEAVE_NO_ACTIVE_CONTRACT`, `LEAVE_BEFORE_CONTRACT_START`,
`LEAVE_ALREADY_PENDING` — avec les messages repris mot pour mot, pour que le chemin Blade
affiche les mêmes flash.

**Espace agent, sous-lot 3a** (les courses et le tableau de bord de l'agent) : voir `app/Domains/Booking/CARTE.md`
— dont les deux `Data` d'une course et `pickup_at` sans décalage.

**Authentification de l'API.** Jeton Bearer Sanctum nommé `api` — jamais du nom du
profil, car `AuthService::login()` (chemin Blade) supprime les jetons ainsi nommés et
tuerait les sessions du front Nuxt. Plafond absolu de 90 jours posé sur `expires_at` à la
création, et fenêtre d'inactivité de 14 jours appliquée par le middleware `token.fresh`
(`EnforceTokenFreshness`) sur le seul groupe de routes API : `config/sanctum.php` reste à
`'expiration' => null` pour ne pas toucher au Blade. Seuils dans `config/identity.php`.

⚠️ `token.fresh` s'exécute **avant** `auth:sanctum` et résout le jeton lui-même : le garde
de Sanctum écrit `last_used_at` à `now()` pendant qu'il authentifie, donc lu après lui ce
champ vaut toujours « à l'instant ». L'ordre est garanti par un
`prependToPriorityList()` dans `bootstrap/app.php` visant l'**interface**
`AuthenticatesRequests` — déclarer l'ordre sur la route ne suffit pas.

La connexion **ne demande pas le profil** : il est résolu en vérifiant le mot de passe
contre tous les comptes portant l'email (l'unicité est sur `(email, profil)`). Une
ambiguïté ressort en `409 PROFIL_AMBIGUOUS` avec la liste des profils, et le front
rappelle l'endpoint en précisant celui choisi. Les échecs incrémentent le compteur de
tous les comptes de l'email, mais un compte verrouillé est écarté des candidats au lieu
de faire échouer la requête entière — sinon s'acharner sur un compte bloquerait l'autre.

La réinitialisation de mot de passe s'appuie sur `password_reset_tokens` **réindexée par
`user_id`** (la table de Laravel, à clé primaire `email`, ne peut pas distinguer deux
comptes partageant une adresse). Un seul email est envoyé, avec un lien par compte ; le
jeton a la forme `{user_id}.{aléa}` pour rester résoluble tout en étant haché en base.
Les liens sont construits sur `FRONT_APP_URL`, qui a donc un second rôle au-delà du CORS.

`POST /public/bookings` est en plus protégée par **Cloudflare Turnstile**
(`App\Shared\Http\Middleware\VerifyTurnstile`, alias de middleware `turnstile`) : le
throttling seul ne protège pas un endpoint anonyme, puisque le partage d'IP des
opérateurs mobiles (CGNAT) interdit de serrer la limite. Le front envoie le champ
`cf_turnstile_token` ; un refus ressort en 422 sur ce champ. **Sans `TURNSTILE_SECRET`,
le middleware se retire** : le local et les tests ne le subissent pas, mais la
production doit impérativement avoir la variable. Si Cloudflare est injoignable, le
choix retenu est de laisser passer la réservation plutôt que de la perdre.

L'API renvoie le prix déjà majoré, avec le montant de la majoration et sa plage
(`PriceQuoteData`) : le landing n'en recopie rien, et suit donc les réglages sans
redéploiement.

## Les réglages (2026-09-29)

`/admin/settings/pricing` et `/admin/settings/vehicle-contracts` (GET, PUT), sous la
seule permission `manage-business-settings`, portée par l'administrateur seul —
`manage-settings`, que l'utilisateur porte aussi, n'est pas réutilisée. Ils remplacent les
ex-`App\Consts\Price` et `VehicleContractConsts`, supprimées.

- **Le prix des courses** (`pricing_settings`) : voir `app/Domains/Booking/CARTE.md`.
- **Les contrats véhicule** (`vehicle_contract_terms`, une ligne par durée ;
  `vehicle_contract_charge_defaults`, une ligne). Le PUT reçoit la liste COMPLÈTE des
  durées : une durée absente est supprimée.

⚠️ **Un contrat véhicule FIGE `daily_amount` et `daily_tax` à sa création**
(`ContractTerms::dailyAmountsFor`), et ne les relit jamais : `GenerateDailyContractPayments`
et `CheckPaymentData` lisent le CONTRAT. Avant, ils relisaient les constantes à chaque
passage — rendre les montants réglables sans les figer aurait changé les versements de
tous les contrats en cours. Un contrat ne reprend les montants des réglages que si sa
durée change. Supprimer une durée ne touche donc aucun contrat.

⚠️ **Une durée doit exister dans les réglages** (422 sur `contract_months` sinon). La durée
« autre », libre, n'avait aucun versement journalier : la génération créait chaque soir un
paiement de 0 FCFA. Les contrats existants de cette sorte ont `daily_amount` à null, et la
génération les écarte en le journalisant (« Contrat véhicule sans versement journalier »)
— c'est au contrat d'être corrigé, en lui donnant une durée proposée.

⚠️ Plus d'accesseur `daily_tax` ni `daily_payment` sur `VehicleContract` : un accesseur
du même nom qu'une colonne la masque.

## Laravel 12 (montée du 2026-09-29)

Montée depuis 11.54 sans changement de code : dépendances compatibles, suite complète verte,
types générés identiques, mêmes routes. Elle efface les trois dernières alertes de
`composer audit`, que Laravel 11 ne corrigera plus.

⚠️ **`'serve' => false` sur le disque `local`** (`config/filesystems.php`) : Laravel 12 lit
cette option, que Laravel 11 ignorait, et ouvrait avec elle `GET` et `PUT storage/{path}`
— servir et RECEVOIR des fichiers privés par URL signée. `NoStorageRouteTest` garde la
porte fermée. Toute option de configuration dormante mérite le même regard à la prochaine
montée.

⚠️ **Aucun test ne part sur le réseau** : `Tests\TestCase` appelle
`Http::preventStrayRequests()`. Un appel HTTP sans `Http::fake()` lève. Découvert à la
montée : cinq tests de réservation publique interrogeaient le vrai OpenRouteService, et
l'un a échoué sur un délai d'attente — ce n'était pas Laravel 12.

## PHP 8.4 (montée du 2026-12-04)

Montée depuis 8.2, qui ne reçoit plus de correctifs de sécurité après le 31/12/2026. Aucun
changement de code : contrainte `"php": "^8.4"` et verrou Composer (aucun paquet monté),
suite complète verte, types générés identiques, mêmes routes, aucune dépréciation — vérifié
avec `LOG_DEPRECATIONS_CHANNEL=stderr php8.4 artisan test` : par défaut le canal
`deprecations` vaut `null` et Laravel JETTE ces messages, un grep de la sortie ou de
`storage/logs` ne prouve donc rien. `round()` change en 8.4 (plus de pré-arrondi) : seuls
diffèrent les quotients inexacts tombant sur un demi (`round(41/40*100)` : 103 → 102) ; les
montants (sommes, écarts, produits entiers) ne bougent pas, un pourcentage de barre de
progression peut perdre un point. En local,
appeler `php8.4` tant que le `php` par défaut de la machine est 8.2 : Composer
(`vendor/composer/platform_check.php`) refuse de démarrer sous 8.2.

## Documentation de l'API (2026-12-XX)

Doc OpenAPI déduite du code par `dedoc/scramble` (gratuit) et `skiexx/laravel-data-scramble`
(lit les `Data`, snake_case compris), choisie le 2026-12-04 parce qu'elle passe
`ApiDocsSchemaTest` — le schéma documenté porte les clés que l'API sert vraiment, sans
aucune annotation. Servie à `/docs/api` (page) et `/docs/api.json`, derrière HTTP Basic
(`API_DOCS_USER`, `API_DOCS_PASSWORD`, `ProtectApiDocs`) : **sans ces variables, 404**.
`config/api-docs.php` liste les domaines publiés ; un domaine y entre une fois rangé et
documenté. La permission de chaque route est lue sur son middleware (`DocumentPermission`) ;
le jeton exigé, sur `auth:sanctum` (`MiddlewareAuthSecurityStrategy`). Les champs
`…_confirmation` qu'exige une règle `confirmed` sont ajoutés au corps documenté depuis les
`rules()` de la `Data` (`DocumentConfirmation`, 2026-12-05 : l'extension ne les voit pas, la doc
menait au 422). ⚠️ `docs/openapi.json`
(pour le développeur externe) est vérifié par `ExportedOpenApiTest` : après tout changement
d'une route publiée ou d'une de ses `Data`, relancer
`php artisan scramble:export --path=docs/openapi.json`. Les outils de dev de Scramble sont
coupés (`dev_tools`) : ils ouvraient une route hors protection dès que `APP_DEBUG` est vrai.

Ce que Scramble ne voit pas, à écrire sur la méthode du contrôleur (rien d'autre à la main) :
- la première ligne du PHPDoc est le résumé, le reste la description — y mettre les refus
  métier (`409 ROLE_IN_USE`…) lus dans l'action, jamais inventés ;
- `#[Created]` quand la méthode renvoie `…->created()` (201), `#[NoContent]` quand elle
  renvoie `response()->noContent()` (204) — `DocumentStatus` corrige le 200 déduit ;
- les paramètres de liste (`filter[…]`, `sort`, `page`, `per_page`) en `#[QueryParameter]` :
  `ListQuery` les lit dans `$request->query()`, invisible pour Scramble ;
- une liste de `Data` se type `array` + `@return list<XData>` : l'extension ne lit pas les
  éléments d'une `DataCollection` ;
- `#[Group('Domaine — Espace')]` sur la classe.
- une validation à la main (`Validator::make` dans une méthode privée) : sortir les règles en
  méthode statique publique et marquer la méthode `#[BodyFromRules]` (`DocumentBodyFromRules`
  construit le corps depuis elles, 2026-12-06 — les lieux populaires) ; un corps avec fichier y
  passe `mediaType: 'multipart/form-data'` (les versements) ;
- `#[FileResponse]` quand la méthode rend un fichier (`#[FileResponse('application/pdf')]` pour
  un PDF) : `DocumentFileResponse` remplace le JSON déduit par un contenu binaire ;
- `pickup_at` est décrit sur chaque schéma qui le porte par `DocumentWallClockTimes` (heure
  murale, sans décalage) : rien à écrire sur les `Data`.

Instantanés de JSON (`tests/Concerns/AssertsResponseSnapshots`) : un instantané absent fait
ÉCHOUER le test hors `UPDATE_SNAPSHOTS=1` (écrit en silence, il se comparait à lui-même) ; un
test qui surcharge `keepDateShape()` garde la forme des dates (chiffres masqués) au lieu de
`<date>`, pour qu'un décalage ajouté ou retiré casse l'instantané — c'est le cas de Booking.

## Le journal d'activité (2026-09-29)

Qui a fait quoi : `spatie/laravel-activitylog`, table `activity_log` (migration fusionnée et
passée en UUID — le paquet publie des morphs entiers). Lecture par
`GET /admin/activity-log` (`view-activity-log`, l'administrateur seul), filtres `event`
(un code, ou un préfixe de groupe comme `booking.`), `causer_id`, `subject_id`, `from`,
`to`, `search`. Purge nocturne des lignes de plus de 12 mois (`activitylog:clean`, 02:00).

**Tout passe par `App\Domains\Audit\Application\ActivityJournal`**, une méthode par
événement, sur le modèle du `Notifier` ; le catalogue des codes est l'enum `ActivityEvent`.
Un domaine rangé porte ses propres traces dans `Application/Journal/` (Booking :
`BookingJournal`, Finance : `FinanceJournal`), qui s'appuient sur `ActivityJournal` pour l'enregistrement.
La phrase est écrite SANS son auteur, figé dans `properties.actor` au moment de l'action.

⚠️ **On trace depuis les CONTRÔLEURS, pas depuis les actions**, pour un geste fait par
quelqu'un : c'est le contrôleur qui connaît l'intention. L'affectation d'un agent passe par
`AcceptBooking` comme une course prise par l'agent — tracée dans l'action, elle dirait
« Koffi a accepté » quand Awa a affecté. Les tâches planifiées tracent depuis leur action,
au nom du « Système ». Toujours APRÈS la réussite ; et le journal n'échoue jamais
bruyamment (une trace manquée va au journal applicatif).

Lot 1 tracé : connexions (réussies, refusées avec l'adresse saisie, verrouillées,
désactivées), déconnexions, appareils, mots de passe ; toutes les écritures sur les
réservations (admin, agent, en ligne, expiration) ; les réglages, avec les seules valeurs
changées. Lot 2 : comptes propriétaires, véhicules et leurs pauses, contrats véhicule,
paiements, commissions. Lot 3 : comptes agents et administrateurs, rôles, disponibilité
et contrats des agents, pauses (demandées par l'agent, validées, refusées, terminées,
saisies, corrigées, supprimées) et leur démarrage planifié. **Tout geste d'écriture de
l'API est désormais tracé** : un nouvel endpoint d'écriture appelle `ActivityJournal`.

⚠️ **Un compte AGENT a pour objet l'agent (`driver`), pas son compte utilisateur** : la
fiche est adressée par l'agent. Les méthodes `account*` du journal prennent l'objet en
second argument pour ce cas.

⚠️ **Un groupe d'événements = un PRÉFIXE de code** (`booking.`, `vehicle.`, `payment.`) :
l'écran filtre un groupe entier par lui. Un nouvel événement prend le préfixe de son
groupe — les contrats véhicule sont `vehicle.contract_*`, les commissions
`payment.commission_*`.

⚠️ **La génération du soir écrit UNE ligne par passage** (« a généré 12 paiements
journaliers »), jamais une par paiement : un par contrat actif et par jour ouvré noierait
le journal. Même règle pour toute tâche planifiée à venir qui produit en masse.

Les traces de compte portent `properties.profil`, exposé en `subject_profil` : un compte
propriétaire et un compte agent ne mènent pas à la même fiche.

## Le récapitulatif du propriétaire, fusionné avec les fiches (2026-09-30)

Voir `app/Domains/Finance/CARTE.md`.

## Le versement au propriétaire (2026-10-22)

Voir `app/Domains/Finance/CARTE.md`.

## Le glossaire propriétaire (2026-10-30)

Spec : `docs/specs/2026-10-30-glossaire-proprietaire-design.md`. Il remplace la FAQ du 2026-10-22, domaine
`Content`. `glossary_terms` (`GlossaryTerm`) : `term`, `term_key` (sans casse ni accents, UNIQUE, sert
d'ordre alphabétique, posé à l'enregistrement), `definition` en Markdown, formule comprise (2026-10-31), `is_visible`.
Écrit par l'administrateur seul (`manage-business-settings`, `/admin/glossary`, `/admin/glossary/terms*`,
chaque écriture rend le glossaire entier) ; lu par le propriétaire (`GET /owner/glossary`,
`view-own-contracts`) : termes visibles, `definition_html`, jamais le Markdown.

- Le Markdown se rend par `AnnouncementBody::toHtml()`, jamais côté client.
- La migration `2026_10_30_100000_create_glossary_terms` convertit les questions : le terme est le texte
  entre guillemets, la visibilité est gardée, les rubriques
  et l'ordre manuel disparaissent. ⚠️ `2026_10_31_100000` a remis les formules dans la définition ; la colonne `formula`, vide, `faq_sections`, `faq_entries` et leurs modèles restent pour le retour
  arrière et les lignes du journal, comme les codes `settings.faq_*` : à retirer par une migration ultérieure.
- Journal `settings.glossary_term_*`, sans jamais recopier une définition. Aucune permission nouvelle.

## La recherche de lieux (2026-10-27)

Voir `app/Domains/Booking/CARTE.md`.

## Communiqués : relance choisie, ajout, duplication (2026-11-04)

Spec : `docs/specs/2026-11-04-communiques-relance-ajout-design.md` (complète celle du 2026-10-13).

- **Relance** (`POST /admin/announcements/{id}/remind`, `RemindAnnouncementData`) : sans `recipient_ids`, les
  non-lus actifs reçus depuis plus d'une heure (`remindable_unread_count`) ; avec, les lignes cochées, lues
  comprises (`DeliverAnnouncement` en `includeRead`). Mot facultatif (200 car.) gardé sur
  `announcements.last_reminder_note` — le job le relit, une remise rejouée renvoie le même texte. Notification
  « Rappel : {titre} », texte = le mot, à défaut le titre ; mot en tête de l'e-mail. Une relance ne touche
  jamais `read_at`. Garde-fou d'une heure par communiqué, inchangé.
- **Ajout** (`send-announcements`) : `GET …/recipients/new` (« les nouveaux du ciblage », sans `sent_by` ni les
  destinataires existants) et `POST …/recipients` (`user_ids` ou `new_from_targeting`), communiqué `sent`
  seulement ; les personnes ajoutées entrent dans `target_user_ids` ; l'envoi d'origine leur part.
- **Dupliquer** (`POST …/duplicate`, `draft-announcements`) : brouillon neuf depuis `sent` ou `withdrawn`,
  fichiers COPIÉS sous son dossier, `skipped_attachments` pour un fichier disparu.
- Journal `announcement.reminded` (`selection`, `note`), `announcement.recipients_added`,
  `announcement.duplicated` (sur le brouillon, `original_id`).

## L'inscription d'un abonnement (2026-10-14)

Voir `app/Domains/Booking/CARTE.md`.

## La fin du contrat propriétaire aux cumuls (2026-10-12)

Voir `app/Domains/Finance/CARTE.md`.

## La préparation d'un véhicule (2026-10-20)

Spec : `docs/specs/2026-10-20-preparation-vehicule-design.md`. Entre la création du contrat
« en attente » et l'arrivée du premier agent, le propriétaire suit une frise d'étapes.

- `preparation_step_templates` : la liste par défaut, réglée par
  `GET|PUT /admin/settings/preparation-steps` (`manage-business-settings`, liste complète).
- `vehicle_contract_preparation_steps` : les étapes d'un contrat, COPIÉES à sa création en
  attente (`PreparationSteps::seedFor`), puis ajustées ; changer la liste par défaut ne les
  touche pas. La dernière, `is_agent_arrival`, ne se touche pas à la main (422).
- **Les étapes suivent le statut** (`PreparationSteps`) : `TakeOverVehicle` et l'activation à
  la main cochent l'arrivée à la date de début ; un retour en attente la décoche (ou crée la
  liste) ; hors attente, toute écriture répond `409 PREPARATION_LOCKED`. Une affectation
  interne ne coche rien : pour le propriétaire, rien ne se passe avant le premier agent.
- Gestes de l'admin sous `/admin/vehicle-contracts/{id}/preparation-steps` (`edit-contracts`) :
  cocher avec une date jamais future, décocher (la preuve part avec), dater de nouveau,
  renommer, ajouter, retirer (décocher d'abord), preuve PDF/JPG/PNG/WEBP de 10 Mo sur le disque
  privé `preparation/{contract_id}/`. Le contrôleur trace (`vehicle.preparation_*`) et notifie
  le propriétaire au seul passage « à faire » → « faite », lu sous verrou.
- Le propriétaire lit `preparation_steps` sur `GET /owner/vehicles/{id}` et
  `preparation_done|total` sur la liste, tant que le contrat est en attente (null ensuite), et
  télécharge la preuve sous la même portée. Aucune permission nouvelle : pas de seeder.

## L'état d'un véhicule et de son agent (2026-10-21)

Spec : `docs/specs/2026-10-21-etat-vehicule-agent-design.md`. **L'état d'un véhicule et celui de
son agent ne découlent que des événements de l'agent** : aucune route ne les écrit plus à la
main. Un Utilisateur avait terminé la pause « changement d'agent » d'un véhicule après une
démission : le propriétaire lisait « Actif » sans agent.

- **Deux arrêts seulement** : la pause agent (panne, accident, motif légal compris — décomptée
  du solde de l'agent) et le changement d'agent (départ). Les motifs `technical`, `accident`,
  `legal`, `other` ne nomment plus que des pauses anciennes.
- ⚠️ **Retirées** : `vehicles/{id}/toggle-status`, `vehicles/{id}/pauses`,
  `vehicle-pauses/{id}/end`, `DELETE vehicle-pauses/{id}`, `drivers/{id}/toggle-availability`,
  et les champs `is_active`/`is_available` de `PUT /admin/drivers/{id}`. Permission
  `manage-vehicle-pauses` retirée du catalogue.
- **Disponibilité** : `SyncDriverAvailability`, le SEUL endroit où elle se décide — un travail
  (contrat agent actif ou affectation interne en cours) ET aucune pause agent COMMENCÉE. Tout flux
  qui touche aux pauses ou au travail d'un agent l'appelle ; ne jamais écrire `is_available`
  ailleurs.
- **Départ** (`EndDriverContract`) : pauses agent commencées clôturées à la date de fin (au plus
  tard aujourd'hui), pauses futures supprimées, véhicule immobilisé, agent indisponible, compte
  FERMÉ. La clôture ne notifie pas « Reprise du véhicule » (`notifyOwner: false`).
- **Gardes** (`VehicleAssignmentRules`) : `assertNotAwaitingRenewal` — un véhicule en
  `agent_change` ne repart que par reconduction (`VEHICLE_AWAITS_RENEWAL`, jamais appelée par
  `CreateRenewalContract`) ; `assertAccountOpen` — un compte fermé ne reçoit ni contrat ni
  affectation interne (`DRIVER_ACCOUNT_DISABLED`). Les formulaires d'agent les enveloppent en
  422 `DRIVER_CREATE_FAILED|DRIVER_UPDATE_FAILED`, message intact.
- **L'administrateur seul** : `manage-driver-accounts` (`drivers/{id}/toggle-status`) et
  `reopen-driver-contracts` (`POST driver-contracts/{id}/reopen`, `ReopenDriverContract` —
  défait la fin : contrat actif, pause annulée, véhicule repris, compte rouvert ; refus
  `DRIVER_CONTRACT_NOT_ENDED|VEHICLE_TAKEN|STATEMENT_VALIDATED`, `DRIVER_HAS_ACTIVE_CONTRACT`).
  Le détail du contrat porte `is_reopenable` et `days_to_generate` ; rien n'est généré d'office.
  **Rejouer le seeder après déploiement.**
- **Le compte d'un propriétaire, à l'administrateur seul aussi** (2026-10-28) : `manage-owner-accounts`
  garde `owners/{id}/toggle-status` (en plus d'`edit-owners`). À la création comme à la modification,
  `is_active` n'est lu qu'avec cette permission : sans elle, le compte naît actif ou garde son statut
  (`OwnerController`), sans refus. **Rejouer le seeder après déploiement.**
- Supprimer un contrat agent terminé défait aussi sa fin (`UndoDriverContractEnd`), relu sous
  verrou ; une reconduction supprimée rouvre la pause `agent_change` qu'elle avait fermée la veille.
- Relecture du 2026-10-21 : un départ ne se date pas dans le futur (`DRIVER_CONTRACT_END_IN_FUTURE`)
  et refuse les demandes de pause en attente (« Départ de l'agent. ») ; le compte d'un agent en
  service ne se ferme pas à la main (`DRIVER_ACCOUNT_IN_SERVICE`) ; la réouverture refuse un
  contrat propriétaire qui n'est plus en cours (`DRIVER_CONTRACT_VEHICLE_CONTRACT_CLOSED`) ; la
  reconduction verrouille le contrat propriétaire avant ses vérifications.
- Recensement en lecture seule avant la prod : `docs/runbooks/scripts-2026-10/audit-etat-vehicule-agent.php`.
- ⚠️ **Le départ n'est pas une pause** (2026-11-03) : la pause véhicule `agent_change` se nomme
  IMMOBILISATION partout. `EndDriverContract` prévient le propriétaire (`Notifier::vehicleImmobilized`,
  après la transaction) ; la liste admin porte `is_immobilized` (et `is_on_pause` faux) et le compteur
  `immobilized`, retiré de `paused`.

## Commandes artisan

- `app:expire-bookings` → `ExpireStaleBookings` : les courses pending dépassées de 24 h
- `app:process-recurring-bookings` → `GenerateDueSubscriptionDays` : les journées J+1 (1 h)
- `app:recover-missed-subscription-bookings` → `ListMissedSubscriptionChildren` + `RecordMissedChild`
- `app:generate-daily {--date=}` → `GenerateDailyContractPayments` (lun-ven, hors jours couverts par une pause véhicule)
- `app:activate-leave-pauses` → `CreateAgentLeavePause` : les pauses véhicule des agents en pause
- `app:generate-remuneration-statements {--month=}` → `GenerateRemunerationStatements` : les brouillons des fiches de rémunération d'un mois (par défaut le mois écoulé)
- `app:regenerate-remuneration-pdfs {--dry-run}` : refait le PDF des fiches VALIDÉES dont le PDF est encore rangé, depuis leurs chiffres figés (même numéro, date, chemin) ; ne touche ni `pdf_generated_at`, ni le compteur de téléchargements, et n'envoie rien
- `app:purge-remuneration-pdfs` : efface les PDF de fiches générés depuis plus de `remuneration.pdf_retention_days` jours ; la fiche reste
- `app:purge-notifications` : chaque nuit à 03:45, les notifications lues de plus de 90 jours et celles des courses terminées ou supprimées (2026-10-27)
- `app:purge-expired-cache` : chaque nuit à 04:00, efface les lignes expirées de la table `cache` (recherche de lieux, 2026-10-27)
- `app:audit-contract-payments` : LECTURE SEULE — plus ancien contrat, paiements sans mois, sans contrat, sur un jour d'arrêt, en double sur un même contrat véhicule (deux agents compris), en attente d'un mois passé

## Scheduler (bootstrap/app.php → withSchedule)

Laravel 11+ sans Kernel.php : le scheduler est déclaré directement dans `bootstrap/app.php`, pas dans routes/console.php.

| Commande                         | Fréquence                     |
| -------------------------------- | ----------------------------- |
| `app:expire-bookings`            | tous les jours à 01:00        |
| `app:process-recurring-bookings` | tous les jours à 01:00        |
| `app:generate-daily`             | lun-ven à 23:30 **heure du Bénin** (`weekdays()`, `timezone('Africa/Porto-Novo')`) |
| `app:activate-leave-pauses`      | toutes les 2 heures           |
| `app:generate-remuneration-statements` | le 1er du mois à 02:00 |
| `app:purge-remuneration-pdfs`   | tous les jours à 03:00        |
| `app:purge-enrollment-id-documents` | tous les jours à 03:30 |
| `app:purge-notifications`        | tous les jours à 03:45        |
| `app:purge-expired-cache`        | tous les jours à 04:00        |

⚠️ **L'application tourne en UTC, le Bénin est à UTC+1.** Seul `app:generate-daily` suit le
fuseau du Bénin (2026-10-07) : à 23:30 UTC, il partait à 00:30 le lendemain au Bénin. Ne pas
y passer les tâches de 01:00 : `next_recurring_date` est enregistrée à 01:00 UTC, et
`app:process-recurring-bookings` lancée à 00:00 UTC ne générerait plus rien.

⚠️ **Une date « pas dans le futur » se borne sur la date du Bénin** (`App\Shared\Support\BeninDate::today()`,
2026-10-23), jamais par `before_or_equal:today` : entre minuit et 1 h au Bénin, `today` en UTC est
encore la veille, et la date du jour serait refusée. Tous les refus de date future d'un formulaire
l'utilisent depuis le 2026-10-26 : étapes, versements, encaissement et établissement (et leurs valeurs
par défaut), période de génération, fin d'un contrat agent, clôture et saisie de pauses passées,
« au moins demain » d'une demande de pause (`BeninDate::tomorrow()`). Les calculs métier (calendrier,
génération, tableaux de bord) restent en UTC.

Sortie ajoutée à `storage/logs/commands.log`. En conteneur, `schedule:run` est lancé chaque
minute par une boucle supervisord (`docker/supervisord.conf`), pas par un cron système.

## Les chiffres mensuels d'un contrat (2026-09-30)

Voir `app/Domains/Finance/CARTE.md`.

## Les fiches de rémunération (2026-09-30)

Voir `app/Domains/Finance/CARTE.md`.

## La réparation du tricycle (2026-11-09)

Voir `app/Domains/Finance/CARTE.md`.

## La reconstitution des fiches (2026-10-01)

Voir `app/Domains/Finance/CARTE.md`.

## Déploiement (Coolify)

Image Docker construite depuis `Dockerfile` (build pack Dockerfile de Coolify), sans
étage Node depuis le 2026-09-27 (plus d'assets à construire) :
nginx + php-fpm + 2 workers `queue:work` + boucle scheduler, orchestrés par supervisord.
`docker/start.sh` attend PostgreSQL, puis lance **`migrate --force` à chaque démarrage**
vide le cache des permissions de Spatie (`permission:cache-reset`, 2026-12-05 : il vit en
base et survivait au redéploiement ; un échec ne bloque pas le démarrage) et reconstruit les caches (config, routes, vues — le gabarit d'e-mail de
réinitialisation est la dernière vue Blade) — les variables d'environnement
n'existent pas au build. Une migration est donc exécutée en production dès que l'image
est déployée : elle doit être compatible avec l'image précédente (rollback).

## Notifications push

Voir `app/Domains/Notification/CARTE.md` (jetons FCM, seul un jeton mort se supprime).

## Points d'attention

- ⚠️ **Aucune fabrique hors des tests.** `fakerphp/faker` est en `require-dev` et le
  `Dockerfile` déploie avec `composer install --no-dev` ; tout code qui l'atteint lève
  « Class "Faker\Factory" not found », depuis `DatabaseServiceProvider`.
  La règle n'est PAS « éviter `fake()` » — elle est plus forte :
  `Factory::__construct` fait `$this->faker = $this->withFaker()` **inconditionnellement**,
  donc **instancier** une fabrique résout `Faker\Generator`, que sa `definition()` appelle
  `fake()` ou non. Un seeder, une commande ou un contrôleur qui doit tourner ailleurs
  qu'en développement crée ses données par `Model::create()`.
  Vérifié le 2026-09-18 en deux temps : retirer `fake()` des définitions n'a PAS suffi.
  `DriverScenarioSeederTest` pose un piège dans le conteneur — toute résolution de
  `Faker\Generator` y lève — et c'est le seul test qui reproduise la panne ; les
  vérifications statiques du source, elles, passaient déjà.
- ⚠️ **PostgreSQL est strict sur le type `uuid`.** Comparer une colonne `uuid` à une
  chaîne qui n'en est pas un ne rend pas « aucun résultat » : cela lève
  `invalid input syntax for type uuid` et fait échouer la requête ENTIÈRE, y compris les
  clauses `orWhere` qui auraient trouvé. Tester la forme avant (`Str::isUuid()`) plutôt
  que de laisser le moteur trancher. Même origine que le piège du `CONCAT` sur les dates :
  ce qui marcherait en MySQL casse ici.
- UUID partout (HasUuid trait), keyType=string, incrementing=false
- PostgreSQL : pas de CONCAT pour dates → (pickup_date::date + pickup_time::time).
  ⚠️ `Driver::hasBlockingPreviousBookings()` violait cette règle et en a payé le prix :
  elle comparait un `CONCAT` SQL à une chaîne PHP bâtie depuis un Carbon, dont la
  conversion glisse « 00:00:00 » entre la date et l'heure. Aucune course antérieure du
  même jour n'était vue comme antérieure. Corrigé le 2026-09-18 — la comparaison porte
  désormais sur des timestamps. Le piège vaut pour **toute** comparaison qui mélange une
  expression SQL et une valeur construite en PHP.
- Spatie : tous les rôles sous guard 'web', model_id en uuid dans model_has_roles
- DataTables : colonne 0 cachée avec timestamp pour tri, type:'num' dans columnDefs
- Sanctum + session : Auth::login() obligatoire en plus de createToken()
- Paiements : voir `app/Domains/Finance/CARTE.md`.
- Pauses : pas de restriction de dépassement, surplus affiché en rouge
- ⚠️ **`LeaveRequestFactory` pose `effective_days` par défaut**, cohérent avec son état
  par défaut `completed`. Une demande `pending` ou `ongoing` n'en a PAS : utiliser les
  états `pending()` et `ongoing()`, qui les remettent à null. Les calculs de solde lisent
  `effective_days ?? requested_days`, donc un résidu fausse silencieusement le solde —
  piège payé le 2026-09-22, sur un test qui attendait 12 et trouvait 9.
- ⚠️ **Les compteurs de pauses sont PAR CONTRAT.** `DriverContractService` remet
  `leave_days_used` à zéro à la clôture d'un contrat, et le droit annoncé vaut
  `2 × contract_months` du contrat courant : les pauses d'un contrat précédent ne doivent
  donc pas grever le solde du nouveau. `getLeaveRequestsByStatus()` filtre sur le contrat
  actif depuis le 2026-09-21 et rend 0 quand il n'y en a pas.

  Trois défauts corrigés ce jour-là, tous visibles sur le même écran d'un agent réel qui
  affichait `total 48 / utilisés 0 / disponibles -5` avec cinq jours dans son historique :

  1. `getContractMonths()` retombait sur 24 mois **même sans contrat actif**, donc l'écran
     annonçait 48 jours de droits à quelqu'un qui n'a pas de contrat ;
  2. `leave_days_used` était lu depuis la COLONNE, jamais mise à jour sur ces agents-là :
     « Jours utilisés : 0 » s'affichait au-dessus de l'historique qui le démentait.
     `getLeaveDaysTaken()` recompte depuis les pauses terminées ;
  3. les pauses d'un contrat clos se déduisaient du solde courant, d'où le `-5`.

  ⚠️ Un « Disponibles à date » NÉGATIF n'est pas un défaut : le dépassement est permis, et
  le négatif dit « vous avez pris d'avance sur votre acquisition ». Ne pas le ramener à 0.

  ⚠️ `leave_days_used` n'est plus la source de vérité des jours pris. La colonne est
  toujours écrite par `markLeaveDaysUsed()` mais ne doit plus être lue directement.

- ⚠️ **Deux routes orphelines retirées le 2026-09-21** : `client.payments.history` et
  `client.leaves.history` pointaient vers des méthodes inexistantes de
  `DashboardController` et répondaient donc 500. La seconde exigeait `view-leaves`, la
  permission d'administration des pauses de TOUS les agents : la garder aurait poussé à
  l'accorder au rôle `client` pour « rendre la route cohérente ».

## Notifications — l'état réel trouvé le 2026-09-21

Voir `app/Domains/Notification/CARTE.md` (les trois défauts corrigés, préférence absente = accord, routes sans permission, `notifications.id` entier).

## Qui est prévenu de quoi

**Tout passe par `App\Domains\Notification\Application\Notifier`**, qui porte la table
de routage. Un domaine rangé porte ses propres envois dans `Application/Notifications/`
(Booking : `BookingNotifications`, Finance : `FinanceNotifications`) ; le `Notifier` garde les événements des domaines
pas encore rangés, et `NotificationChannel` porte l'envoi. Ne JAMAIS appeler `PushSender` directement depuis une action :
éparpiller les envois rendrait impossible de répondre à « qui reçoit quoi ? » autrement
qu'en relisant le dépôt entier.

| Événement | Destinataire |
|---|---|
| Réservations : nouvelle, acceptée, démarrée, terminée, annulée, révoquée, rouverte, abonnement transféré, inscription reçue | voir `BookingNotifications` (`app/Domains/Booking/CARTE.md`) |
| Demande de pause déposée | les administrateurs |
| Pause validée / refusée | l'agent concerné |
| Véhicule mis en pause / reprise | le propriétaire du véhicule |
| Véhicule immobilisé (départ de l'agent, 2026-11-03) | le propriétaire du véhicule — « Véhicule immobilisé », date du premier jour sans agent, jamais le mot « pause » ni le motif du départ |
| Paiement validé ou annulé, versement enregistré, fiche émise ou annulée, cumuls du contrat | voir `FinanceNotifications` (`app/Domains/Finance/CARTE.md`) |

**La liste des notifications** (2026-10-27) : voir `app/Domains/Notification/CARTE.md` (`visible()`, purge).

⚠️ « Les administrateurs sont prévenus de toutes les actions agent » ne veut PAS dire
qu'ils reçoivent tout : une pause validée ne leur revient pas, puisque c'est l'un d'eux
qui vient de la valider.

⚠️ Paiements : seule l'ACTION (validation, annulation) est notifiée, jamais la création — voir `app/Domains/Finance/CARTE.md`.

**Pour câbler un nouvel événement**, suivre `docs/ajouter-une-notification.md`.

⚠️ **Les notifications d'administrateur ne portent pas d'URL** tant que l'espace admin du
front Nuxt n'est pas migré : une destination vers un écran inexistant est pire qu'aucune
destination. Les chemins futurs sont en commentaire à chaque appel.

⚠️ **Les notifications partent APRÈS la transaction, jamais dedans.** Dedans, un push
serait envoyé pour une opération qu'un `rollback` annulerait ensuite. Et `Notifier`
n'échoue jamais bruyamment : une notification est un effet de bord, elle ne doit pas
pouvoir empêcher d'accepter une course ou d'enregistrer un paiement. Les échecs vont au
journal.

Deux fichiers de tests, et il faut les deux : `NotificationRoutingTest` vérifie la table
en isolant le `Notifier` — surtout par des assertions NÉGATIVES, un routage trop large ne
casse rien de visible mais noie les destinataires — et `NotificationHooksTest` vérifie que
les actions l'appellent réellement, ce que le premier ne dit pas.

## Identity : appareils connectés, comptes désactivés, unicité par profil

Voir `app/Domains/Identity/CARTE.md`.

## ⚠️ Le garde d'authentification est mémorisé entre deux requêtes de test

Le garde de Sanctum mémorise l'utilisateur qu'il a résolu, et l'instance survit d'une
requête de test à l'autre **dans une même méthode**. Sans `Auth::forgetGuards()` avant de
changer de jeton, la deuxième requête s'exécute encore sous le PREMIER compte, quel que
soit l'en-tête envoyé.

Le symptôme fabrique des **faux positifs** : un test de portée « un compte ne touche pas
les données d'un autre » passe sans rien prouver, puisque les deux requêtes viennent en
réalité du même compte. Le problème n'existe pas en production, où chaque requête part
d'un conteneur neuf.

Tout test qui authentifie deux comptes doit appeler `Auth::forgetGuards()` entre les
deux — voir le helper `entete()` de `NotificationsApiTest`.
