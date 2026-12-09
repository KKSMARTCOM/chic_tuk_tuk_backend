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

⚠️ **La branche `prod` ne porte plus l'application Blade** (vérifié le 2026-12-09 : `app/Http/Controllers`
ne contient que `Controller.php`, pas de `routes/web.php`). Un correctif de production s'écrit dans
l'action de domaine ; il se reporte sur `staging` à la main, les domaines y étant rangés autrement.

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
php artisan app:remind-overdue-provisional-starts  # 08:00 au Bénin : débuts d'agent à confirmer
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

### User

- profil : admin | client | driver | owner
- Rôles Spatie, recomptés après seeder le 2026-10-06 : admin (73 permissions), utilisateur
  — ex-`lecteur` — (50), driver (7), client (6), proprietaire (5) — 77 permissions au
  catalogue (comptes non refaits depuis : le 2026-10-22 ajoute `view-`, `create-` et
  `edit-disbursements`, à l'utilisateur et à l'admin). Ajout du 2026-10-06 : `override-contract-amount`, à l'administrateur
  seul — le total d'un contrat propriétaire suit le réglage de sa durée, sauf contrat
  négocié (`CheckContractTotal`). Avant : 68 au catalogue après le retrait de la section
  « Tarifs » (2026-09-27), qui a emporté les quatre `*-pricing` — `driver` et `client`
  portaient `view-pricing` sans qu'aucune route ne l'exige. U2 (2026-09-26) avait
  retiré `create-`, `edit-` et `delete-permissions`, après l'ajout des `*-contracts`, de
  `delete-commissions`, `edit-payments` et `delete-payments`, et le retrait des trois
  `manage-contracts|commissions|payments`. Les lignes retirées restent en base sans aucun
  rôle : le seeder ne supprime rien.
  ⚠️ `driver` est passé de 7 à 8 le 2026-09-18 : `view-dashboard` lui manquait, alors que
  l'espace agent a un tableau de bord. La navigation du front se construisant sur les
  permissions EFFECTIVES, l'agent n'avait aucune entrée de menu vers son écran d'accueil.
  ⚠️ Le rôle `client` avait le même défaut, **corrigé le 2026-09-21** : il est passé de 6
  à 7 permissions avec `view-dashboard`. `tests/Feature/Identity/RolePermissionCoverageTest.php`
  parcourt désormais les routes déclarées et vérifie que le rôle de référence de chaque
  profil porte les permissions que son espace exige — cette classe de défaut s'était
  produite deux fois.
- ⚠️ **`lecteur` n'est PAS un rôle en lecture seule**, contrairement à ce que ce fichier
  affirmait et à ce que suggère son libellé de production, « Utilisateur ». Sur ses 41
  permissions, **27 sont des écritures** : `create-drivers`, `edit-drivers`,
  `manage-payments`, `manage-settings`, `manage-commissions`, `manage-pricing`,
  `approve-leave-requests`, `delete-leaves`, `moderate-testimonials`… Il ne lui manque,
  par rapport à `admin`, que la gestion des rôles et des permissions, et quelques
  suppressions (propriétaires, véhicules, contrats) — véhicules ouverts le 2026-09-25,
  contrats le 2026-09-26.
  Vérifié en base le 2026-09-17 ; l'état est conservé sur décision explicite, mais le
  libellé décrit mal ce niveau d'accès.
- **La source de vérité des rôles et permissions est
  `database/seeders/ReferenceRolesAndPermissionsSeeder.php`**, et le code y fait foi :
  `syncPermissions` remet chaque rôle dans l'état décrit, donc toute attribution faite
  depuis l'écran d'administration des rôles est **temporaire**. Une permission qui doit
  durer s'ajoute dans ce fichier. C'est ce qui empêche la base de développement et la
  production de divergenter — deux écarts avaient été relevés le même jour avant sa
  mise en place.
- Relations : driver(), vehicles(), vehicleContracts(), fcmTokens(), pushSubscriptions()

### Booking

- Colonnes clés : is_recurring, parent_booking_id, subscription_driver_id,
  trip_type (go/return), round_trip, return_time, week_days,
  remaining_days, next_recurring_date, subscription_end_date,
  is_revoked, revoked_at, expired_at, status (pending/confirmed/in_progress/completed/cancelled/expired)
- Accessors : is_subscription_parent, is_subscription_child, is_simple_return,
  subscription_label, subscription_index, commission_preview, driver_earning_preview
- Méthode : isVisibleToDriver(driverId)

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

- Colonnes : driver_id, vehicle_contract_id, driver_contract_id,
  payment_month, payment_type (commission/contract/bonus/other), net_amount, amount,
  status (pending/completed/cancelled/failed)
- Paiements journaliers auto via commande `app:generate-daily` (lun-ven, hors jours de pause ou d'immobilisation)

### LeaveRequest

- Colonnes : driver_id, driver_contract_id, dates (array), rejection_reason,
  status (pending/ongoing/completed/rejected — « approved » a été retiré par la migration
  2026_08_12_220013 : une demande acceptée passe directement à `ongoing`)

## Logique booking — points critiques

### Courses simples

- Course unique sans AR : status=pending, visible par tous
- Course unique avec AR : course aller créée + course retour cachée (subscription_driver_id=null)
- Quand agent accepte l'aller → subscription_driver_id=A sur la retour → visible par A seulement
- Course retour : is_simple_return = parent_booking_id non null + parentBooking.is_recurring=false

### Abonnements

- Parent : is_recurring=true, whereNull(parent_booking_id)
- Enfants : is_recurring=false, whereNotNull(parent_booking_id), parentBooking.is_recurring=true
- Cron à 1h du matin (lun-dim selon week_days) : crée J+1 depuis le parent
- next_recurring_date = veille du jour J+1 à 1h
- subscription_driver_id propagé depuis le parent sur tous les enfants
- Révocation : is_revoked=true, subscription_driver_id=null sur la course révoquée uniquement
- Résiliation : il n'existe PAS de statut `suspended` (ni en base, ni dans le code).
  Un abonnement dont le parent est encore en attente ou accepté s'annule : le parent et
  ses enfants pending passent en `cancelled`.
  ⚠️ **Le parent EST la course du premier jour.** Quand elle est faite (ou non traitée),
  la résiliation passe par `TerminateSubscription` (2026-09-27) : plus de
  jours ni de rattrapages, courses à venir annulées, et le parent GARDE son statut. Le
  Blade le passait à « Annulée », ce qui sortait ce jour, conduit, du revenu d'abonnement
  de l'agent. `BookingLifecycle::isRunningSubscription()` porte la règle du Blade :
  `remaining_days > 1` ou des trajets à rattraper.
- Transfert à un autre agent : `TransferSubscription` (livré en production le 2026-09-25,
  déplacé dans le domaine et exposé à l'API le 2026-09-27).
- Génération des jours : `GenerateDueSubscriptionDays` (commande de 1 h) et
  `CatchUpSubscriptionDays` (à l'acceptation), qui s'appuient tous deux sur
  `GenerateNextSubscriptionDay`. Expiration : `ExpireStaleBookings` ; une course enfant
  non prise passe « non traitée » par `RecordMissedChild`, qui rattrape le trajet.

### AcceptBooking — Acceptation

- Vérifie isVisibleToDriver()
- Abonnement parent sans titulaire → subscription_driver_id=A + retour abonnement liée
- Course aller simple AR → subscription_driver_id=A sur la retour simple

### CancelBooking — 3 cas

1. Enfant abonnement → cancelled + copie liée au titulaire (agent doit révoquer depuis disponibles)
2. Parent abonnement → cancelled + enfants pending annulés + recréation parent (+ retour cachée si AR)
3. Course unique → cancelled + recréation (+ gestion course retour si AR)

### ListAvailableBookings(driverId)

- Course unique aller (avec ou sans AR) → tout le monde
- Abonnement parent sans titulaire → tout le monde
- Abonnement parent avec titulaire → titulaire seul
- Enfant abonnement lié → titulaire seul
- Enfant abonnement révoqué → tout le monde
- Retour simple liée → agent seul (qui a accepté l'aller)
- Retour d'abonnement liée → agent seul (branche omise de ce fichier jusqu'au 2026-09-18 ;
  la requête en compte **neuf**, pas huit)
- Retour révoquée → tout le monde
- ⚠️ `AvailableBookingsDifferentialTest` fige, forme par forme, ce que rendait
  l'ancienne implémentation Blade — dix formes, trois observateurs, listes ordonnées.
  C'est ce test, et non cette liste, qui fait foi.

### Courses d'un agent

- Acceptées : `ListAssignedBookings` (`driver_id` = l'agent, statuts `confirmed` et
  `in_progress`, rien d'autre — aucune recomposition par `subscription_driver_id`).
- Historique : `ListBookingHistory`, paginé par 10.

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
- **Échecs imprévus : chaque méthode de contrôleur les attrape**, dans un `try/catch`
  explicite, comme les contrôleurs Blade du projet. Le rendu branché dans
  `bootstrap/app.php` couvre déjà toute exception, mais il ne sert que de dernier
  recours : le contrôleur journalise avec son contexte métier et renvoie un **code
  propre à l'opération** (`LOGIN_FAILED`, `LOGOUT_FAILED`, `PROFILE_READ_FAILED`,
  `PASSWORD_CHANGE_FAILED`, `PASSWORD_RESET_FAILED`) plutôt qu'un `SERVER_ERROR`
  générique, ce qui donne au front de quoi réagir et au support de quoi filtrer les
  journaux.

  Trois règles dans chacun de ces `try/catch` :

  1. ⚠️ **Relancer d'abord `ValidationException` et `ApiException` intactes**, dans un
     `catch` placé avant le général — sans quoi un refus d'identifiants (422) ou un
     verrou de compte (423) se transformerait en 500.
  2. Attraper **`\Throwable`**, pas `\Exception` : les `\Error` (TypeError,
     ValueError) n'héritent pas d'`Exception` et passeraient sous le nez du `catch`.
  3. Le message de l'exception va **au journal seulement**. Contrairement au chemin
     Blade où il finit en message flash, ici il partirait au client, et il contient
     régulièrement un fragment SQL ou un chemin de fichier.

  `tests/Feature/Identity/InternalFailureTest.php` verrouille les trois.

  Exception unique : `PasswordController::forgot` journalise **sans renvoyer d'erreur**.
  Un échec ne peut y survenir que pour une adresse existante, donc toute réponse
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

**Les commissions** (`/admin/commissions*`, domaine `Finance`, P1) — liste, fiche,
annulation. ⚠️ **Une commission s'ANNULE, elle ne se supprime plus** (décidé le
2026-09-26) : elle reste visible et ne compte plus dans ce que l'agent doit. L'annulation
porte `delete-commissions`, réservée à l'administrateur ; la route Blade « destroy »
n'exigeait aucune permission et effaçait la ligne.

**Les paiements** (`/admin/payments*`, domaine `Finance`, P2) — liste avec ses sept
compteurs, fiche, création, modification, validation, annulation, suppression. La fiche
porte la **situation de l'agent** (`BuildDriverSituation`, 2026-10-02) : commissions dues
et payées, paiements du contrat agent EN COURS (à défaut le dernier) — validés, en
attente, en retard —, et revenu d'abonnement ; le dossier agent porte la même.
`/admin/drivers/{driver}/payments` a été retirée ce jour-là : la liste filtrée par agent la
remplace, et les commissions se filtrent par agent et par statut (`active` = due). ⚠️ Le Blade n'exigeait **aucune** permission
sur la ressource, la validation ni l'annulation : `view-`, `create-`, `edit-` (qui couvre
validation et annulation) et `delete-payments`, la dernière réservée à l'administrateur.
Décidé le 2026-09-26 :

- ⚠️ **On ne modifie, ne valide et ne supprime qu'un paiement EN ATTENTE**
  (`PAYMENT_NOT_EDITABLE`, `PAYMENT_NOT_PENDING`, `PAYMENT_NOT_DELETABLE`). **Un paiement
  validé s'annule** ; on n'annule pas deux fois (`PAYMENT_ALREADY_CANCELLED`). Valider et
  annuler notifient l'agent — rien n'empêchait jusque-là de valider un paiement annulé.
- ⚠️ **La modification ne change ni le type, ni l'agent, ni le contrat, ni le statut.** Le
  formulaire Blade ne portant pas le type, un paiement de contrat redevenait une
  commission ; son statut retombait à « en attente » ; et il passait sur le contrat
  ACTUEL de l'agent.
- **Les plafonds ne comptent plus les paiements annulés comme payés**
  (`PAYMENT_EXCEEDS_BALANCE`) : commission restante et solde du contrat véhicule
  excluent désormais les annulés, qui bloquaient des paiements légitimes.
- La recherche des deux listes était un `orWhere` non groupé, qui échappait à tous les
  autres filtres ; elle est groupée et insensible à la casse.
- Le dossier agent comptait commissions et paiements de commission annulés.

**Les comptes administrateurs** (`/admin/users*`, domaine `Identity`, U1) — liste et
compteurs, création, modification, statut, mot de passe, suppression. Le mot de passe
initial se génère côté front. Décidé le 2026-09-26 :

- ⚠️ **Les écritures du Blade n'exigeaient que `view-users`**, que porte `utilisateur` :
  il pouvait créer un compte `admin`. API et routes Blade exigent désormais `create-`,
  `edit-` et `delete-users` ; le générateur Blade reste ouvert à qui crée un agent ou un
  propriétaire.
- ⚠️ **On n'attribue que ce qu'on possède** (`ROLE_BEYOND_ACTOR`, `AdminAccountRules`) :
  attribuer un rôle, ou agir sur un compte, exige de détenir toutes ses permissions.
- Le rôle est obligatoire et pris parmi les rôles d'administration (ni `driver`, ni
  `proprietaire`, ni `client`) ; `/users/{id}` ne voit que les comptes `profil=admin`.
- Sur son propre compte : ni désactivation, ni changement de rôle, ni suppression
  (`USER_SELF_DEACTIVATION`, `USER_SELF_ROLE_CHANGE`, `USER_SELF_DELETION`).
- Désactiver un compte ou changer son mot de passe efface ses jetons.
- ⚠️ **Un administrateur qui a enregistré des réservations ne se supprime pas**
  (`USER_NOT_DELETABLE`) : le Blade l'inscrit dans `bookings.user_id`, en cascade.
- L'unicité e-mail/téléphone porte sur les comptes administrateurs, comme l'index
  `(email, profil)` en base.

**Les rôles et le catalogue des permissions** (`/admin/roles*`, `/admin/permissions`,
domaine `Identity`, U2) — liste des rôles, fiche, création, modification, suppression, et
le catalogue en lecture. Décidé le 2026-09-26 :

- ⚠️ **Les cinq rôles de référence sont en LECTURE SEULE à l'écran**
  (`ROLE_REFERENCE_LOCKED`, `ReferenceCatalog::roleNames()`, lu dans le seeder) : le seeder,
  rejoué au déploiement, effacerait toute modification. Les rôles créés à l'écran restent
  modifiables et supprimables.
- ⚠️ **Le catalogue des permissions ne s'écrit plus.** `create-`, `edit-` et
  `delete-permissions` ont quitté le catalogue, et la route Blade orpheline
  `permissions/{permission}/assign-roles` avec elles. Seules les permissions de référence
  s'affichent et s'attribuent : les reliquats en base n'y paraissent pas.
- Le nom technique d'un rôle naît du slug de son libellé et **ne bouge plus** : le Blade le
  recalculait à chaque modification, et renommer « Administrateur » cassait
  `hasRole('admin')`. Un slug déjà pris ou vide est un 422, plus un 500.
- Un rôle porté par des comptes ne se supprime pas (`ROLE_IN_USE`) ; on n'accorde que les
  permissions qu'on possède (`ROLE_BEYOND_ACTOR`).
- Les routes Blade des rôles ont chacune leur permission (elles n'exigeaient que
  `view-roles`) et suivent les mêmes règles ; `PermissionFamily` range les permissions
  par famille, dans l'ordre du menu.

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

**Espace agent, sous-lot 3a** (`routes/api/v1/driver.php`) : quatre lectures
(`bookings/available`, `bookings/assigned`, `bookings/history`, `dashboard`) et cinq
écritures (`bookings/{id}/accept|start|complete|cancel|revoke-subscription`), sous
`['token.fresh', 'auth:sanctum', 'abilities:driver']` + `permission:view-bookings` sur
les lectures et `edit-bookings` sur les écritures. Le vocabulaire reste `bookings`, jamais
« rides ».

⚠️ **Les routes Blade de l'agent ne portent aucune permission**, seulement
`profil:driver` : l'API est donc plus stricte. Le rôle `driver` de référence porte bien
les deux permissions, mais un agent réel à qui elles manqueraient perdrait l'accès.

⚠️ **Deux classes `Data` distinctes** pour une course selon qu'elle est disponible ou
acceptée. `AvailableBookingData` ne porte **aucune coordonnée client** — ni téléphone, ni
nom, ni demandes particulières, ni prix — parce que l'écran des courses disponibles n'en
affiche aucune. C'est une règle de confidentialité portée par la structure, pas par des
champs facultatifs : ne rien y ajouter de tout cela.

⚠️ **`pickup_at` part en ISO 8601 SANS décalage** (`2026-10-05T08:00:00`). `pickup_date` et
`pickup_time` décrivent une heure murale, pas un instant ; l'application tourne en UTC et
le Bénin est à UTC+1, donc suffixer un décalage déplacerait l'affichage d'une heure.
`started_at` et `completed_at`, eux, viennent de colonnes `timestamp` et gardent le leur.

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

- **Le prix des courses** (`pricing_settings`, une ligne) : prix de base, prix au km,
  majoration horaire et sa plage sans majoration (bornes incluses). ⚠️ Le prix de base
  est AUSSI le minimum d'une course : `BASE_PRICE` et `MINIMUM_PRICE` valaient tous deux
  1 000 et ont fusionné — deux réglages distincts auraient permis qu'une course de 2 km
  coûte moins qu'une d'1 km. Une réservation garde son prix.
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

## Le journal d'activité (2026-09-29)

Qui a fait quoi : `spatie/laravel-activitylog`, table `activity_log` (migration fusionnée et
passée en UUID — le paquet publie des morphs entiers). Lecture par
`GET /admin/activity-log` (`view-activity-log`, l'administrateur seul), filtres `event`
(un code, ou un préfixe de groupe comme `booking.`), `causer_id`, `subject_id`, `from`,
`to`, `search`. Purge nocturne des lignes de plus de 12 mois (`activitylog:clean`, 02:00).

**Tout passe par `App\Domains\Audit\Application\ActivityJournal`**, une méthode par
événement, sur le modèle du `Notifier` ; le catalogue des codes est l'enum `ActivityEvent`.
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

`GET /owner/vehicles/{id}/payments` → `BuildMonthlyPayoutRecap`, un `MonthlyPayoutData` par
mois, avec un `status` :

| Mois | `status` | Chiffres |
| --- | --- | --- |
| fiche validée | `validated` | les chiffres FIGÉS de la fiche, `has_pdf` |
| mois en cours | `current` | `BuildStatementFigures` sans fiche, `is_estimate` |
| mois clos ≥ `first_month`, sans fiche validée | `review_pending` | les jours seulement ; montants à `null` |
| mois clos < `first_month` | `before_statements` | les jours et les recettes validées ; solde à `null` |

⚠️ Un mois clos sans fiche validée n'annonce AUCUN solde : la relecture peut le changer.
Le report automatique du déficit (2026-09-29) a disparu — le compte de charges des fiches le
remplace (`ChargeLedger`).

**Les paiements un par un** (2026-10-07) : `GET /owner/vehicles/{id}/payment-list`
(`view-own-payments`, `ListOwnerVehiclePayments`), à côté du récapitulatif. Les paiements de
CONTRAT des contrats de CE propriétaire sur ce véhicule — un véhicule qui a changé de mains
ne montre pas l'historique de l'ancien —, payés et en attente seulement. ⚠️ Une ligne ne
porte que la date, le NET et le statut (`OwnerPaymentListItemData`) : ni brut, ni taxe, ni
agent, décidé avec l'utilisateur. Filtres `month` (`Y-m`), `status`, `from`, `to` (bornes
incluses ; une valeur mal formée est ignorée) ; `totals` (payé, en attente) porte sur tout
le filtre. Ne dépend pas de l'interrupteur des fiches.

Les fiches, côté propriétaire (`StatementController`, Finance/Owner, sous
`view-own-payments`) : `GET /owner/vehicles/{id}/statements` (les validées) et
`GET /owner/statements/{id}/pdf`. ⚠️ La portée passe par le VÉHICULE du propriétaire : la
fiche d'autrui, un brouillon ou une fiche annulée répondent **404**, jamais 403. Tant que la
tâche en file n'a pas rangé le PDF : **409 `STATEMENT_NOT_READY`**.

L'état d'un véhicule pour son propriétaire (`VehicleOwnerState`) : `active`, `paused`, ou
`immobilized` — une pause en cours de motif `agent_change`, le véhicule attend un nouvel
agent. `OwnerContractSummaryData` porte les cumuls des historiques (payé, en attente,
charges prélevées par les fiches validées, progression vers le revenu cible, solde de
pauses) ; `OwnerContractDetailData::latestStatement`, les chiffres figés de la dernière
fiche validée — l'aperçu n'en recalcule aucun.

## Le versement au propriétaire (2026-10-22)

Spec : `docs/specs/2026-10-22-versement-proprietaire-design.md`. Le comptable (rôle Utilisateur)
enregistre ce que l'agence a versé au propriétaire, par contrat propriétaire, sans le rattacher
à un mois : `owner_disbursements` (`OwnerDisbursement`, `DisbursementMethod`).

- **Trois chiffres, un seul calcul** (`BuildDisbursementSummary`) : cumul revenu net = somme SQL
  des `balance_due` des fiches VALIDÉES (un mois sans fiche ajoute 0 — le « Cumul Revenu net
  mensuel » de la fiche, qui reprend l'historique d'avant `first_month`, n'est PAS ce chiffre) ;
  revenu versé = versements `recorded` ; dû = la différence, brute chez l'admin (négative si une
  fiche est annulée après des versements), ramenée à 0 chez le propriétaire.
- ⚠️ **Plafond sous verrou du contrat propriétaire** : enregistrer au plus le dû, corriger au plus
  le dû + l'ancien montant — `422 DISBURSEMENT_EXCEEDS_OUTSTANDING` avec `outstanding`.
- Corriger (`PATCH /admin/disbursements/{id}`, multipart : le client envoie un POST
  `_method=PATCH`) et annuler (motif obligatoire) ; un annulé ne se corrige plus
  (`409 DISBURSEMENT_CANCELLED`) et ne se supprime jamais. Un contrat qui a des versements ne se
  supprime pas. Preuve sous `disbursements/{contrat}/` (disque privé).
- Permissions `view-`, `create-`, `edit-disbursements` au rôle `utilisateur`. **Rejouer le seeder
  après déploiement.**
- **Propriétaire** : `GET /owner/vehicles/{id}/disbursements` — `summary` et, par versement, la
  date, le montant et `has_proof` SEULEMENT (ni moyen, ni référence, ni note, décidé avec
  l'utilisateur) ; ses seuls contrats du véhicule ; `null` tant que les fiches sont masquées.
- **Notification** (`Notifier::disbursementRecorded`) seulement si `paid_on ≥
  REMUNERATION_DISBURSEMENT_NOTIFY_FROM` (à régler sur le jour de la livraison ; absent : jamais),
  fiches visibles et propriétaire du contrat encore propriétaire du véhicule. La régularisation
  de l'historique reste donc silencieuse.
- **E-mail du Service Comptabilité** (2026-10-26) : `DisbursementMail` part en file avec la
  notification, aux mêmes conditions, si le propriétaire a une adresse — preuve en pièce jointe si
  elle existe encore à l'envoi, sinon « Nous vous informons du versement… ». L'e-mail de la fiche
  (`RemunerationStatementMail`) a pris le même ton : « Bonjour {nom} », signature « Service Comptabilité ».
- **Depuis l'ajout d'un paiement** (essai staging du 2026-10-22) : `GET /admin/disbursements/contracts`
  (`create-disbursements`, `ListDisbursableContracts`) liste les contrats qui ont au moins une fiche
  validée, avec propriétaire, immatriculation et dû ; le versement part ensuite par la route du contrat.
- Avant la régularisation en prod : `docs/runbooks/scripts-2026-10/audit-fiches-avant-versements.php`
  (lecture seule) liste les mois clos sans fiche validée.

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

Spec : `docs/specs/2026-10-27-recherche-de-lieux-design.md`. Les fronts n'interrogent plus aucun
moteur : `GET /public/places?q=…` (publique, `throttle:public-places`, 120/min par IP) rend au plus
8 `PlaceSuggestionData` (`label`, `detail`, `lat`, `lng`, `source` `popular|osm`) et
l'`attribution` OpenStreetMap. Sous 2 caractères : liste vide sans appel ; plus de 100 : 422.

- **L'ordre** (`SearchPlaces`) : au plus 5 lieux populaires actifs dont un mot du nom ou d'un autre
  nom commence par la saisie, sans casse ni accents (`PlaceText`), le début du nom d'abord ; puis
  Photon. Un résultat Photon du même nom à moins de 300 m d'un lieu populaire retenu est écarté.
- **Photon** (`QueryPhoton`, `services.photon.url` / `PHOTON_URL`, vide = le serveur public de
  Komoot) : centré sur Cotonou, 3 s, `User-Agent` nommé ; Bénin et zone desservie seulement
  (`OsmPlaceFilter`, les bornes des réservations), sans commerces ni services — écoles, marchés,
  hôpitaux, lieux de culte et gares gardés. Réponse en cache **6 h** par saisie normalisée.
  L'essai du 2026-10-27 a ajouté : sans habitations (`building=house`, `apartments`…), sans
  hébergements privés (`tourism=guest_house`… ; l'hôtel reste) ni limites (`boundary`) ; doublons du
  moteur fusionnés (même nom à moins de 300 m, ou même nom et même ligne grise à moins de 3 km) ; les
  lieux à moins de **25 km** du centre de Cotonou passent devant, dans l'ordre de Photon, qui pèse peu
  la distance. Un résultat qui reprend le nom OU un autre nom d'un lieu populaire retenu, à moins de
  300 m, est écarté. Un `q` qui n'est pas un texte (`q[]=…`) vaut une saisie vide.
- ⚠️ **Repli** : Photon en échec (délai, statut, corps sans `features`) → Nominatim (`QueryNominatim`),
  JAMAIS en cache, échec journalisé en avertissement ; les deux en échec → les seuls lieux
  populaires, en 200. Un échec n'est jamais mis en cache. Le repli est limité à **une requête par
  seconde** (`RateLimiter`, clé `places-nominatim-fallback`) : Nominatim interdit l'autocomplétion
  plus rapide, et tout part de l'IP du serveur. Une réponse Photon de forme inattendue
  (`TypeError`…) déclenche aussi le repli, jamais un 500.
- ⚠️ **Le cache ne garde que des tableaux**, jamais d'objets : le cache `database` désérialise, et un
  `PlaceSuggestionData` ou un modèle sérialisé casserait au premier changement de classe. Les lignes
  expirées sont effacées chaque nuit à 04:00 (`app:purge-expired-cache`) : le cache `database` ne
  les supprime qu'à la relecture, et chaque saisie de la recherche en crée une.
- **Les lieux populaires** (`popular_places`, `PopularPlace`) : `/admin/settings/popular-places`
  (`manage-business-settings`, l'administrateur seul), GET/POST/PUT/DELETE, chaque route rend la
  liste entière. Nom unique sans casse ni accents (vérifié en PHP, « Ce lieu existe déjà »), 10 autres
  noms au plus, coordonnées dans la zone. La liste active est en cache sans durée
  (`PopularPlacesCache`), effacée à CHAQUE écriture. Journal `settings.popular_place_added|updated|removed`
  (les seuls champs changés ; une modification sans changement n'écrit rien). Aucune permission
  nouvelle : pas de seeder.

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

Spec : `docs/specs/2026-10-14-inscription-abonnement-design.md`. Tout parent d'abonnement
naît avec une `SubscriptionEnrollment` (`CreateBooking` → `CreateEnrollment`) et son jeton de
64 caractères, valable 30 jours ; `POST /public/bookings` rend `enrollment_url`. Le landing lit
et envoie par `GET|POST /public/enrollments/{token}` (`EnrollmentAccess` : forme vérifiée avant
toute requête, 410 `ENROLLMENT_ALREADY_SUBMITTED|LINK_EXPIRED|BOOKING_CLOSED`). L'admin seul
voit les réponses (`enrollment` sur la fiche, `view-bookings`), les corrige et renouvelle le lien
(`edit-bookings`), télécharge la pièce par route authentifiée ; filtre `filter[enrollment]`.

- ⚠️ **L'inscription SUIT le parent recréé** par `CancelBooking` (cas 2) : sans cela, son lien
  mourrait avec la course annulée.
- ⚠️ La pièce d'identité (disque privé, `enrollments/{id}/…`) est effacée par
  `app:purge-enrollment-id-documents` (03:30) 3 mois après la fin de l'abonnement ; la ligne
  garde `id_document_purged_at`. ⚠️ Résilié ou annulé, c'est 3 mois après la RÉSILIATION, pas
  après la fin prévue (2026-10-15) : `TerminateSubscription` pose
  `bookings.subscription_terminated_at`, seule trace du jour, le parent gardant son statut.
- Le lien se FERME aussi à la résiliation (`EnrollmentAccess::bookingClosed`, 2026-10-20) ;
  la fiche admin le dit (`link_closed`) et refuse alors le renouvellement
  (`409 ENROLLMENT_BOOKING_CLOSED`). La LECTURE du lien est limitée à 300/min, l'envoi à
  30 : ouvert depuis WhatsApp, le lien est lu par le serveur du landing, une IP pour tous.

## La fin du contrat propriétaire aux cumuls (2026-10-12)

Spec : `docs/specs/2026-10-12-fin-aux-cumuls-design.md`. ⚠️ **Ce qui revient à l'agence
s'écrit à DEUX endroits qui doivent rester d'accord** : `Payment::scopeForOwner()` (SQL, ce
que voit le propriétaire) et `Payment::isAgency()` (l'étiquette « Agence » de l'admin). Sur un
contrat soldé : daté après la fin, ou — du dernier mois — laissé hors de la fiche finale
(encore en attente, ou encaissé après elle, réglé le 2026-10-20). Un contrat soldé ne change
plus de statut par le formulaire.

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

## La date de début provisoire (2026-12-09)

Spec : `docs/specs/2026-12-09-date-de-debut-provisoire-design.md`. Un contrat agent naît PROVISOIRE (`start_confirmed_at` null, statut `active`) : aucun paiement, ni fin, ni pause, ni paiement manuel (`409 DRIVER_CONTRACT_NOT_STARTED`, `LEAVE_CONTRACT_NOT_STARTED`) ; seuls les véhicules aux étapes faites sont proposés, et l'arrivée paraît cochée « Démarrage prévu le … » sans l'être.
- `POST /admin/driver-contracts/{id}/confirm-start` (`ConfirmDriverContractStart`) fait ce que faisait l'arrivée d'un agent (fin de pause, reprise du véhicule, disponibilité) et génère les jours passés depuis la date réelle — jamais future, jamais avant l'ajout de l'agent, jamais dans un mois à fiche validée ; le jour même aussi à partir de 23:00 au Bénin.
- La date PRÉVUE n'est jamais passée (création, édition, reconduction, modification, report). `POST …/postpone-start` reporte et prévient le propriétaire ; supprimer un contrat provisoire lui annonce l'arrivée annulée. Le propriétaire ne voit jamais le nom de l'agent.
- ⚠️ Les commissions des courses de l'agent provisoire se rattachent à son contrat (`CreatePayment`) : pour un contrat provisoire, seuls une pause ou un paiement de CONTRAT verrouillent (`DriverContractRules::hasHistory`, `contract_payments_count`) ; supprimé, il les laisse détachées.
- Les contrats d'avant la migration sont effectifs (`start_confirmed_at` = `created_at`), et la colonne vaut l'instant par défaut : l'image précédente crée des contrats effectifs. ⚠️ Un retour arrière impose de confirmer ou de supprimer d'abord les contrats provisoires, que l'ancienne image paierait. `DriverContract::scopeEffective()` filtre la génération du soir.
- Rappel aux administrateurs chaque matin tant que la date prévue est passée (`app:remind-overdue-provisional-starts`).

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
- `app:remind-overdue-provisional-starts` → `RemindOverdueProvisionalStarts` : un rappel aux administrateurs par contrat agent provisoire dont le début prévu est passé (date du Bénin)
- `app:audit-contract-payments` : LECTURE SEULE — plus ancien contrat, paiements sans mois, sans contrat, sur un jour d'arrêt, en double sur un même contrat véhicule (deux agents compris), en attente d'un mois passé

## Scheduler (bootstrap/app.php → withSchedule)

Laravel 11+ sans Kernel.php : le scheduler est déclaré directement dans `bootstrap/app.php`, pas dans routes/console.php.

| Commande                         | Fréquence                     |
| -------------------------------- | ----------------------------- |
| `app:expire-bookings`            | tous les jours à 01:00        |
| `app:process-recurring-bookings` | tous les jours à 01:00        |
| `app:generate-daily`             | lun-ven à 23:30 **heure du Bénin** (`weekdays()`, `timezone('Africa/Porto-Novo')`) |
| `app:activate-leave-pauses`      | toutes les 2 heures           |
| `app:remind-overdue-provisional-starts` | tous les jours à 08:00 **heure du Bénin** |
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

`ContractMonthCalculator` (`app/Domains/Finance/Domain`) est le SEUL endroit où se
calculent les jours et les montants d'un mois de contrat véhicule. Le récapitulatif du
propriétaire, ses mois effectués et son solde de pauses le lisent ; la fiche de
rémunération le lira. Spec : `docs/specs/2026-09-30-fiches-de-remuneration-design.md`.

- Jour ouvré = du lundi au vendredi, au calendrier, sans jours fériés.
- Chaque jour est classé UNE fois (`ContractMonthCalendar`) : PAUSE s'il est couvert par
  une pause d'agent ou une pause véhicule `agent_leave`, IMMOBILISATION s'il est couvert
  par une autre pause véhicule, sinon COMPTABILISÉ. L'ancien récapitulatif additionnait
  les pauses d'agent et leurs pauses véhicule automatiques : mêmes jours comptés deux fois.
- ⚠️ Les pauses d'agent se lisent sur DEUX sources, `leave_requests` (en cours ou
  terminées) et `vehicle_pauses` `agent_leave`. `AddHistoricalLeave` ne crée jamais de
  pause véhicule : ne lire que `vehicle_pauses` ferait de ces jours des jours
  comptabilisés. Constaté en base le 2026-09-30 (9 pauses d'agent sur 11).
- Un mois sans jour comptabilisé n'est pas TRAVAILLÉ : aucune charge, et il ne compte pas
  dans les mois effectués — un contrat de 24 mois avec un mois non travaillé en dure 25.
- Le calendrier fait foi, les paiements lui sont rapprochés : un paiement sur un jour
  d'arrêt, ou un jour comptabilisé sans paiement, est une anomalie, pas une correction.
- La génération du soir saute tout jour couvert par une pause véhicule.
- Le montant investi est une donnée d'affichage PORTÉE PAR LE CONTRAT depuis le 2026-10-14
  (`vehicle_contracts.invested_amount`) : saisi à la création, à défaut COPIÉ de
  `vehicle_contract_terms.invested_amount` pour sa durée (`ContractTerms::investedAmountFor`),
  qui ne sert plus qu'à le proposer. La migration a recopié celui des réglages sur les contrats
  existants. Il se corrige par `PATCH /admin/vehicle-contracts/{id}/invested-amount`
  (`edit-contracts`), permis même avec un agent actif — aucun calcul ne le lit —, refusé sur un
  contrat annulé, tracé au journal (`vehicle.contract_invested_amount_updated`).
- La date de fin du contrat n'est plus exposée au propriétaire ; les accesseurs
  `planned_end_date` et `extended_end_date` restent pour l'administration.

## Les fiches de rémunération (2026-09-30)

Chaque mois, une fiche par contrat véhicule dit au propriétaire ce que son tricycle a
rapporté, ce qui est prélevé en charges, et ce qui lui est dû. Spec :
`docs/specs/2026-09-30-fiches-de-remuneration-design.md`, §4, §5 et §7.

- **Brouillon, puis fiche figée.** Un brouillon (`draft`) ne stocke que ses saisies —
  prélèvements par ligne (`null` = valeur proposée), reste d'ouverture, note — et se
  RECALCULE à chaque lecture (`BuildStatementFigures`). La validation copie tous les
  chiffres dans `figures` (JSON, `StatementFigures::toArray()`) : une fiche validée ne se
  relit plus jamais depuis les paiements. Elle ne se modifie pas : elle s'ANNULE
  (`CancelRemunerationStatement`, motif obligatoire), garde son numéro et son PDF, et un
  brouillon la remplace (`replaces_id`). Une seule fiche NON annulée par contrat et par
  mois (index unique partiel).
- **Rattachement des paiements.** À la validation, les paiements comptés (recettes du mois,
  et recouvré : validés en retard d'un mois antérieur) reçoivent
  `payments.remuneration_statement_id`. Un paiement ne compte ainsi que dans une seule
  fiche. Rattaché à une fiche validée, il ne s'annule plus —
  `409 PAYMENT_IN_VALIDATED_STATEMENT` ; l'annulation de la fiche le détache.
- **Ordre et concurrence.** La validation est refusée tant que la fiche du mois précédent
  du même contrat existe sans être validée (`STATEMENT_PREVIOUS_NOT_VALIDATED`). Le numéro
  `FR-2026-10-001` est attribué sous un verrou consultatif PostgreSQL par mois
  (`pg_advisory_xact_lock`), et le rattachement vérifie le nombre de lignes touchées
  (`STATEMENT_PAYMENTS_CHANGED`).
- **Le compte de charges** (`ChargeLedger`, classe pure) remplace, pour les fiches, le
  report automatique du déficit : dû par mois TRAVAILLÉ, reste à recouvrer par ligne
  (ouverture + dû − prélevé des fiches validées), valeur proposée servie dans l'ordre
  internet, Spotify, manager dans la limite de ce que le mois rapporte. ⚠️ **La valeur proposée est
  la charge DU MOIS, pas le reste à recouvrer** (décidé le 2026-11-02) : l'admin décide de recouvrer
  les arriérés en saisissant plus, jusqu'au reste à recouvrer. L'estimation du propriétaire suit la
  même proposition. Au-delà du revenu total, la part au-delà règle toujours tout le reste (2026-10-12). Deux refus `422` :
  prélever plus que le reste d'une ligne, et un solde dû négatif. Ils sont vérifiés à
  l'enregistrement ET à la validation ; `ValidateRemunerationStatement::blockers()` les
  annonce à l'écran avant le clic.
- **Mise en service.** `config('remuneration.first_month')` (`REMUNERATION_FIRST_MONTH`) :
  aucune fiche avant ce mois, et ses paiements antérieurs ne comptent jamais en recouvré.
  Les cumuls d'une fiche partent de cet historique ; ses charges sont réputées prélevées,
  moins le reste d'ouverture saisi sur la PREMIÈRE fiche du contrat.
- ⚠️ **Ni cachet, ni signature, ni ligne « Le gérant »** depuis le 2026-10-05 : le bas de
  la fiche s'arrête à « Fait à Cotonou, le … », et la validation n'attend plus rien du
  serveur (`STATEMENT_BRANDING_MISSING`, `app:check-remuneration-branding`, les réglages
  `branding_dir` et `signatory` ont disparu). Le logo a perdu son monogramme « ka » le même
  jour ; logo et filigrane sont versionnés dans `resources/pdf/remuneration-statement/`.
  Les anciens PDF se refont par `app:regenerate-remuneration-pdfs`.
- **Le PDF** (dompdf, `RemunerationStatementPdf`, gabarit
  `resources/views/pdf/remuneration-statement.blade.php`, police Montserrat embarquée) est
  rangé sur le disque privé, `statements/2026/FR-2026-10-001.pdf`, et ne sort que par les
  routes authentifiées. dompdf met ses métriques de police en cache dans
  `storage/framework/cache/dompdf`.
- **L'envoi** se fait APRÈS la transaction de validation, par une tâche en file
  (`IssueRemunerationStatement`, 3 essais) : PDF, notification, e-mail avec la fiche en
  pièce jointe. Relançable — un PDF rangé n'est pas refait, une fiche envoyée
  (`sent_at`) ne repart pas.
- **Permissions** : `view-`, `edit-` (générer, ajuster), `validate-remuneration-statements`
  (valider, envoyer ou renvoyer, régénérer le PDF) — les trois au rôle `utilisateur` depuis
  le 2026-10-02 — et `cancel-remuneration-statements` (annuler), détachée de la validation
  ce jour-là et laissée à l'administrateur seul, comme `purge-remuneration-statements`.
  **Rejouer le seeder après déploiement.**
- **Le détail porte `siblings`** (2026-10-07) : les fiches du même contrat, par mois, pour
  passer d'un mois à l'autre sans revenir à la liste. Sans les annulées, sauf la fiche
  ouverte ; dans un mois, l'annulée précède celle qui la remplace.
- Le document s'appelle « Fiche de rémunération », jamais « facture ».
- **Un jour comptabilisé est un jour payé** (2026-10-22, spec
  `docs/specs/2026-10-22-formule-fiche-design.md`) : jours comptabilisés = jours du calendrier
  (ouvrés − pause − immobilisation, `calendarDays`) − paiements en instance posés sur un jour du
  calendrier + paiements recouvrés ; **total recettes = jours × montant journalier**
  (`totalRevenue`), sur lequel se calculent la coupe au revenu total, les charges
  (`ChargeLedger::violationsFor` compris) et le solde dû. `isWorked` reste lu sur le
  calendrier. Les paiements datés après `end_date` sont ignorés.
- ⚠️ **Aujourd'hui n'entre au calendrier qu'une fois son paiement né** (23:30, essai staging du
  2026-10-22, `ContractMonthCalculator::range`) : avant, le brouillon du mois en cours le comptait sans
  paiement et montrait un écart d'un jour. Un jour d'arrêt, qui n'attend aucun paiement, compte dès le matin.
- ⚠️ **Un écart (`gap` = total − encaissés − recouvrés) BLOQUE la validation**, avec ses causes
  (`gapCauses`) : jour sans paiement, paiement un jour d'arrêt, montant différent du journalier.
  Il se corrige avant la validation. Un test qui valide une fiche sans la payer passe par un
  contrat à `daily_amount` 0, ou par des paiements journaliers : un paiement global unique
  fait un écart.
- **Une fiche validée se relit par `PresentStatementFigures`**, jamais par
  `StatementFigures::fromArray` directement : une fiche d'avant la formule est recomposée
  (recouvrés = ses paiements rattachés d'un mois antérieur) si son total tombe juste, et garde
  sinon l'ancienne présentation (`legacyLayout`). L'estimation du mois en cours chez le
  propriétaire (`ownerEstimate`) retranche aussi les jours sans paiement : elle n'annonce
  jamais d'argent non reçu.

## La réparation du tricycle (2026-11-09)

Spec : `docs/specs/2026-11-09-reparation-sur-la-fiche-design.md`. L'agence avance une réparation et se
rembourse sur les recettes suivantes, SANS annuler de paiement : deux saisies de brouillon,
`repair_opened` (montant ouvert sur cette fiche, null = 0, n'importe quelle fiche) et `repair_deducted`
(retenu, null = proposé = min(reste à rembourser, total recettes)).

- Le reste à rembourser se lit sur les fiches VALIDÉES antérieures (`figures.repair_opened` −
  `figures.repair_deducted`) ; une fiche d'avant l'évolution les relit à 0.
- La retenue se prend sur le total recettes AVANT tout le reste : coupe au revenu total, charges,
  solde dû se calculent sur `T − R`. ⚠️ **La retenue n'entre dans aucun cumul** (`priorRevenue` la
  retranche) : le contrat dure d'autant plus.
- Un mois tout entier parti à la réparation ne doit AUCUNE charge (rien en arriéré) ; un mois
  partiellement retenu suit la règle des charges habituelle.
- Refus 422 sur `repair_deducted` (`ChargeLedger::repairViolations`) : au-delà du reste, au-delà du
  total recettes — à l'enregistrement et dans `blockers()`, SEULS (les refus des charges attendent). La
  validation fige `repair_deducted` ; chaque ligne de charges porte `month_due` (la charge du mois sans la
  règle du mois tout retenu) pour la prévisualisation ;
  l'annulation recopie les deux saisies dans le brouillon de remplacement.
- PDF : « Réparation du tricycle » et « Reste à rembourser » sous le total recettes, seulement si la
  fiche porte une réparation. Propriétaire : `MonthlyPayout.repair_deducted` ; l'estimation du mois en
  cours retient la proposition.

## La reconstitution des fiches (2026-10-01)

Rejouer dans le système la chronologie des paiements et des fiches depuis le plus ancien
contrat. Spec : `docs/specs/2026-10-01-reconstitution-des-fiches-design.md`, procédure §9.

- **Générer une période** : `POST /admin/driver-contracts/{id}/payments/preview|generate`
  (`create-payments`), pour un contrat agent EN COURS OU TERMINÉ. `ContractPaymentPlanner`
  classe chaque jour (hors contrat, week-end, pause d'agent, immobilisation, payé, annulé,
  à générer) ; la génération du soir s'en sert aussi. ⚠️ Le contrat véhicule est celui DU
  CONTRAT AGENT, jamais le contrat actif du véhicule.
  ⚠️ **Un véhicule rapporte une fois par jour** : un jour déjà payé par N'IMPORTE QUEL agent
  du contrat véhicule est « payé » (le jour où A part et B arrive). Les deux générateurs
  verrouillent le contrat agent PUIS le contrat véhicule — toujours dans cet ordre.
- ⚠️ **La date décide, pas l'ordre des clics.** `payments.collected_on` (encaissement) et
  `remuneration_statements.issued_on` (établissement) : recettes = encaissés au plus tard à
  la date de la fiche ; en instance = en attente ou encaissés après ; recouvré = mois
  antérieurs à fiche validée, encaissés au plus tard à cette date. Un paiement validé SANS
  date compte comme encaissé. Un encaissement qu'une fiche déjà arrêtée aurait dû compter
  est refusé (`CheckCollectionDate`).
- **Validation groupée** `POST /admin/payments/validate-batch`, silencieuse par défaut ;
  correction de la date d'un paiement validé non rattaché :
  `PATCH /admin/payments/{id}/collected-on`.
- **« Valider sans envoyer »** (`send: false`, `delivery = none`) : PDF produit, ni
  notification ni e-mail ; son annulation ne prévient pas le propriétaire.
- **Envoyer, ou renvoyer, une fiche validée** (2026-10-02) :
  `POST /admin/remuneration-statements/{id}/send` (`validate-remuneration-statements`),
  `SendRemunerationStatement`. Passe `delivery` à `email`, efface `sent_at` — sans quoi
  `IssueRemunerationStatement` ne repartirait pas — et relance la tâche, qui reprend le PDF
  rangé : rien n'est recalculé. Refusé en 409 sur une fiche non validée ou un PDF effacé.
- **L'interrupteur des fiches côté propriétaire** (2026-10-02,
  `REMUNERATION_OWNER_VISIBLE`, `true` par défaut) : éteint en production le temps de la
  reconstitution. Une seule lecture, `RemunerationStatement::visibleToOwners()`. Éteint :
  les routes propriétaire des fiches en 404, le récapitulatif sans mois `validated` ni
  `review_pending` (tout mois clos en `before_statements`, le mois en cours sans solde,
  recouvré ni charges : ils dépendent des fiches antérieures), `latest_statement` et
  `charges_deducted` à `null`, et toute validation AVEC envoi comme tout envoi refusés en
  409 `STATEMENTS_HIDDEN_FROM_OWNERS`. « Valider sans envoyer » reste ouvert.
- ⚠️ **Le numéro vient de `remuneration_statement_numbers`**, un compteur par mois qui ne
  recule jamais : compter les fiches réattribuerait un numéro après
  `DELETE /admin/remuneration-statements/cancelled` (`purge-remuneration-statements`, une
  permission que seul le rôle `admin` porte — **rejouer le seeder après déploiement**).
- **Verrous, toujours dans cet ordre** : contrat agent, contrat véhicule, paiements. Valider
  ou corriger un paiement et figer une fiche verrouillent le contrat véhicule : un
  encaissement ne se glisse pas pendant qu'une fiche du même contrat se fige.
- **PDF** : un an de vie (`pdf_purged_at`, `410 STATEMENT_PDF_EXPIRED`), régénérés par
  `POST /admin/remuneration-statements/{id}/pdf` ; le propriétaire télécharge 3 fois
  (`owner_download_count`, `403 STATEMENT_DOWNLOAD_LIMIT`), l'admin sans limite.
- **Nettoyer avant de reconstituer** : les anomalies (sans mois, sans contrat, sur un jour
  d'arrêt, doublon du même jour, en attente d'un mois passé) se définissent dans
  `ContractPaymentAnomalies`, que l'audit compte ET que la liste filtre
  (`filter[anomaly]=…`). Annulation groupée avec motif `POST /admin/payments/cancel-batch`
  (`edit-payments`, silencieuse par défaut). ⚠️ **La liste masque les paiements annulés
  par défaut** ; `filter[status]=cancelled` les montre, et
  `DELETE /admin/payments/cancelled` (`purge-payments`, l'administrateur seul) vide les
  paiements de CONTRAT annulés — rejouer le seeder après déploiement. Avec `payment_ids`
  (2026-11-03), seulement la sélection, tout ou rien : `409 PAYMENT_NOT_FOUND`, ou
  `PAYMENT_NOT_CANCELLED` pour un paiement non annulé ou une commission.
- **Saisie manuelle** d'un paiement de contrat : `driver_contract_id` (contrat même terminé)
  et `payment_month` = mois de la date. Avant, ces paiements naissaient sans mois et
  n'entraient dans aucune fiche.

## Déploiement (Coolify)

Image Docker construite depuis `Dockerfile` (build pack Dockerfile de Coolify), sans
étage Node depuis le 2026-09-27 (plus d'assets à construire) :
nginx + php-fpm + 2 workers `queue:work` + boucle scheduler, orchestrés par supervisord.
`docker/start.sh` attend PostgreSQL, puis lance **`migrate --force` à chaque démarrage**
et reconstruit les caches (config, routes, vues — le gabarit d'e-mail de
réinitialisation est la dernière vue Blade) — les variables d'environnement
n'existent pas au build. Une migration est donc exécutée en production dès que l'image
est déployée : elle doit être compatible avec l'image précédente (rollback).

## Notifications push

- Jetons FCM enregistrés par l'API (`RegisterDevice`, table `fcm_tokens`), envoi par
  `PushSender` (kreait/laravel-firebase). La PWA et son service worker vivent dans le
  front `client` ; le backend n'en sert plus aucun.
- ⚠️ **Seul un jeton MORT se supprime** (2026-10-07) : inconnu de Firebase (`NotFound`) ou
  invalide — la règle de `SendReport` de la bibliothèque. Tout autre refus garde le jeton et
  se journalise (« Push refusé par Firebase »). Avant, chaque échec supprimait le jeton sans
  trace : quand Google a refusé la clé du compte de service (`invalid_grant`), tout appareil
  disparaissait à sa première notification, et les push ne partaient plus pour personne.
  Diagnostic en prod : `docs/runbooks/scripts-2026-10/check-push.php` (dépôt de docs),
  lecture seule, valide les jetons sans rien envoyer.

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
- Paiements : commission/driver_earning calculés à la completion, pas à la création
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

À l'ouverture du sous-lot 3c, la lecture du code a révélé que **la chaîne de
notification n'a jamais fonctionné**. Trois défauts indépendants se masquaient l'un
l'autre :

1. ⚠️ **`FcmToken` n'avait pas le trait `HasUuid`** alors que sa clé primaire est un
   `uuid` NOT NULL sans défaut. Eloquent croyait la clé auto-incrémentée, omettait la
   colonne, et PostgreSQL refusait la ligne : `POST /fcm/token` levait une
   `QueryException` à **chaque** appel. Aucun appareil n'a donc jamais été enregistré, et
   le seul déclencheur de l'application — une réservation créée prévient les agents —
   parcourait toujours une liste vide.
2. ⚠️ **Rien n'écrivait jamais dans `notifications`.** La table existe depuis janvier et
   la cloche de l'en-tête la lit, mais aucune ligne de code n'y insérait quoi que ce
   soit.
3. ⚠️ **`notification_preferences` n'était lu par personne.** L'écran de réglages
   écrivait `push_notifications: false` et l'envoi ne le consultait pas.

Les trois sont corrigés, avec les tests qui les reproduisent (`tests/Feature/Notification/`).

⚠️ **Une préférence ABSENTE vaut ACCORD**, à l'envoi comme à l'affichage.
`notification_preferences` vaut `{}` pour tous les comptes existants : lire l'absence
comme un refus couperait les notifications de toute la flotte en un déploiement. Seul un
`false` explicite désactive. `FcmNotificationService::acceptePush()` et
`NotificationPreferencesData::fromUser()` doivent rester d'accord là-dessus.

La préférence porte sur le **push seul** : la trace en base est écrite dans tous les cas,
pour que refuser les alertes système ne revienne pas à se priver de l'information dans
l'application.

**Les routes `/api/v1/notifications/*` ne portent ni `abilities:` ni `permission:`**, et
c'est délibéré : c'est toute l'application — agent, client, admin, propriétaire — qui est
installée et notifiée. La portée vient de `Auth::user()`, comme pour `/auth/me`.

⚠️ **`notifications.id` est un ENTIER auto-incrémenté**, seule exception aux uuid du
projet : la table date de janvier. Le front doit le typer en `number`.

## Qui est prévenu de quoi

**Tout passe par `App\Domains\Notification\Application\Notifier`**, qui porte la table
de routage. Ne JAMAIS appeler `FcmNotificationService` directement depuis une action :
éparpiller les envois rendrait impossible de répondre à « qui reçoit quoi ? » autrement
qu'en relisant le dépôt entier.

| Événement | Destinataire |
|---|---|
| Nouvelle réservation | tous les agents |
| Course acceptée / démarrée / terminée / annulée / révoquée | les administrateurs |
| Demande de pause déposée | les administrateurs |
| Pause validée / refusée | l'agent concerné |
| Véhicule mis en pause / reprise | le propriétaire du véhicule |
| Véhicule immobilisé (départ de l'agent, 2026-11-03) | le propriétaire du véhicule — « Véhicule immobilisé », date du premier jour sans agent, jamais le mot « pause » ni le motif du départ |
| Paiement **validé** ou **annulé** | l'agent concerné, lui seul |
| Versement enregistré (2026-10-22) | le propriétaire du contrat, s'il l'est encore du véhicule — seulement si `paid_on ≥ REMUNERATION_DISBURSEMENT_NOTIFY_FROM` (absent : jamais) et fiches visibles ; ni correction ni annulation. Dans les mêmes conditions, l'e-mail `DisbursementMail` (2026-10-26), preuve jointe s'il y en a une |

**La liste des notifications** (2026-10-27, spec `docs/specs/2026-10-27-liste-des-notifications-design.md`) :
`GET /notifications?filter=unread|all`, `PATCH /{id}/unread`, `DELETE /{id}`, `DELETE /read` (les
lues seulement, `{ deleted: n }`). ⚠️ **La notification « Nouvelle réservation disponible » des
agents porte `data.kind = booking_available` et `data.booking_id`**, et `Notification::visible()`
la cache — liste ET compteur — dès que sa course n'est plus `pending` sans agent, chez tous les
agents ; elle revient si la course redevient libre. C'est une règle de LECTURE : rien n'est écrit
à l'acceptation, et toute lecture des notifications d'un compte passe par `visible()`. La
comparaison se fait en texte (`bookings.id::text`), et `coalesce` sur `kind` évite qu'une charge
nulle ne cache une notification. Purge `app:purge-notifications` (03:45) : lues de plus de 90 jours
(sur `created_at`, pas de `read_at`), et « course disponible » d'une course terminée ou supprimée.

⚠️ « Les administrateurs sont prévenus de toutes les actions agent » ne veut PAS dire
qu'ils reçoivent tout : une pause validée ne leur revient pas, puisque c'est l'un d'eux
qui vient de la valider.

⚠️ **C'est l'ACTION sur un paiement qui est notifiée, jamais sa création.** La création
est majoritairement automatique — `generateDailyPaymentForContract()` tourne chaque soir
du lundi au vendredi pour chaque contrat — et la notifier enverrait à chaque agent une
alerte quotidienne perpétuelle pour une écriture sur laquelle il n'a rien à faire. La
validation et l'annulation, elles, sont des gestes d'administrateur qui changent quelque
chose pour l'agent.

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

## Les appareils connectés (2026-09-29)

`GET /auth/sessions` liste les sessions VALIDES du compte (ni expirées, ni inactives au-delà
de la fenêtre glissante), `DELETE /auth/sessions/{id}` en coupe une, `POST /auth/logout-others`
coupe toutes sauf la courante — ce que fait aussi le changement de mot de passe, par la même
action `RevokeOtherDeviceSessions`. La session courante ne se révoque pas par
`DELETE` (`409 SESSION_IS_CURRENT`) : pour elle, c'est `/auth/logout`. Celle d'un autre
compte répond 404.

La connexion retient `ip_address` et `user_agent` (brut, le front en tire le libellé) sur
`personal_access_tokens` ; les jetons antérieurs n'en ont pas.

⚠️ **`fcm_tokens.personal_access_token_id` part EN CASCADE avec le jeton.** Avant, un
appareil déconnecté par révocation ou par changement de mot de passe continuait de recevoir
les notifications, contenu compris : rien ne reliait l'appareil à sa session.
`RegisterDevice` rattache la ligne à la session courante, et la rattache de nouveau quand
un même téléphone se reconnecte. Pour que la cascade joue, toute révocation doit effacer
le jeton EN BASE (`delete()`), jamais le marquer.

## ⚠️ Un compte désactivé perd l'accès à sa requête suivante

Jusqu'au 2026-09-26, **seule la connexion vérifiait `is_active`** : un jeton déjà émis
survivait à la désactivation jusqu'à son expiration. `Sanctum::authenticateAccessTokensUsing`
(`AppServiceProvider`) refuse désormais tout jeton dont le compte est inactif — 401, et le
front renvoie à la connexion, qui répond `ACCOUNT_DISABLED`. Le jeton n'est pas effacé :
réactiver le compte le rend valide. `DisabledAccountSessionTest` le couvre.

## ⚠️ L'unicité e-mail/téléphone porte sur `(valeur, profil)`

C'est ce que dit la base (`users_email_profil_unique`, `users_phone_profil_unique`), et la
connexion en tire parti : une même personne peut être agent et propriétaire, et
`PROFIL_AMBIGUOUS` lui demande lequel. Toute règle `unique` sur `users` se restreint donc au
profil concerné. Réaligné le 2026-09-26 : F1 avait conclu à tort à une contrainte globale
(propriétaires), comme le profil de l'API, les réglages Blade et le propriétaire créé depuis
la fiche d'un agent ; le Blade, lui, vérifiait les propriétaires parmi les clients.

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
