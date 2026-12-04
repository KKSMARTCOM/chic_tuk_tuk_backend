# Identity — la carte du domaine

Les comptes et l'accès : qui se connecte, avec quel jeton, depuis quels appareils, et ce
que chaque compte a le droit de faire. Un seul modèle `User` pour les quatre profils
(`admin`, `client`, `driver`, `owner`), des rôles et permissions Spatie, des jetons Sanctum.
Rangé et documenté le 2026-12-XX (spec `docs/specs/2026-12-04-architecture-et-doc-openapi-design.md`).

## Modèles (`Domain/Models`)

- `User` — tout compte, quel que soit son profil ; alias de morph map `user`.
- `Role` — rôle Spatie, avec `label` et `description` ; alias `role`.
- `Permission` — permission Spatie, avec `label` et `description` ; alias `permission`.

## Routes

Compte (`routes/api/v1/auth.php`, tous profils, sans `permission:`) :

| Méthode | Chemin | Accès | Action |
| --- | --- | --- | --- |
| POST | `/auth/login` | public, `throttle:auth-login` | `AuthenticateUser` |
| POST | `/auth/logout` | jeton | (jeton courant effacé) |
| GET | `/auth/me` | jeton | `UserData::fromModel` |
| PATCH | `/auth/profile` | jeton | `UpdateProfile` |
| POST | `/auth/password` | jeton | `ChangePassword` |
| POST | `/auth/password/forgot` | public, `throttle:auth-password` | `SendPasswordResetLinks` |
| POST | `/auth/password/reset` | public, `throttle:auth-password` | `ResetPassword` |
| GET | `/auth/sessions` | jeton | `ListDeviceSessions` |
| DELETE | `/auth/sessions/{id}` | jeton | `RevokeDeviceSession` |
| POST | `/auth/logout-others` | jeton | `RevokeOtherDeviceSessions` |

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/users` | `view-users` | `ListAdminUsers` |
| POST | `/admin/users` | `create-users` | `CreateAdminUser` |
| PUT | `/admin/users/{user}` | `edit-users` | `UpdateAdminUser` |
| POST | `/admin/users/{user}/status` | `edit-users` | `SetAdminUserStatus` |
| POST | `/admin/users/{user}/password` | `edit-users` | `UpdateAdminUserPassword` |
| DELETE | `/admin/users/{user}` | `delete-users` | `DeleteAdminUser` |
| GET | `/admin/roles` | `view-roles` | `ListRoles` |
| GET | `/admin/roles/{role}` | `view-roles` | `FindRole` |
| POST | `/admin/roles` | `create-roles` | `CreateRole` |
| PUT | `/admin/roles/{role}` | `edit-roles` | `UpdateRole` |
| DELETE | `/admin/roles/{role}` | `delete-roles` | `DeleteRole` |
| GET | `/admin/permissions` | `view-permissions` ou `create-roles` ou `edit-roles` | `ListPermissionCatalog` |

La doc OpenAPI (`/docs/api`, sections « Identity — Compte » et « Identity — Admin ») détaille
chaque route : paramètres, réponse, refus métier.

## Règles et pièges

L'architecture de l'authentification (jeton nommé `api`, ability du profil, 401 JSON,
verrou de compte) est transverse : CLAUDE.md, « Architecture auth ». Le reste :

### Le modèle User et les rôles de référence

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
- Relations : driver(), bookings(), driverBookings(), testimonials(), fcmTokens(), vehicles(),
  vehicleContracts() (`pushSubscriptions()`, citée ici jusqu'au 2026-12, n'existe plus)

### Les comptes administrateurs et les rôles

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

### Les appareils connectés (2026-09-29)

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

### ⚠️ Un compte désactivé perd l'accès à sa requête suivante

Jusqu'au 2026-09-26, **seule la connexion vérifiait `is_active`** : un jeton déjà émis
survivait à la désactivation jusqu'à son expiration. `Sanctum::authenticateAccessTokensUsing`
(`AppServiceProvider`) refuse désormais tout jeton dont le compte est inactif — 401, et le
front renvoie à la connexion, qui répond `ACCOUNT_DISABLED`. Le jeton n'est pas effacé :
réactiver le compte le rend valide. `DisabledAccountSessionTest` le couvre.

### ⚠️ L'unicité e-mail/téléphone porte sur `(valeur, profil)`

C'est ce que dit la base (`users_email_profil_unique`, `users_phone_profil_unique`), et la
connexion en tire parti : une même personne peut être agent et propriétaire, et
`PROFIL_AMBIGUOUS` lui demande lequel. Toute règle `unique` sur `users` se restreint donc au
profil concerné. Réaligné le 2026-09-26 : F1 avait conclu à tort à une contrainte globale
(propriétaires), comme le profil de l'API, les réglages Blade et le propriétaire créé depuis
la fiche d'un agent ; le Blade, lui, vérifiait les propriétaires parmi les clients.

## Ce qu'il trace, qui il prévient

- `Application/Journal/IdentityJournal` : connexions (réussies, refusées), déconnexions,
  appareils coupés, mots de passe changés ou réinitialisés, comptes créés, modifiés,
  (dés)activés, supprimés, rôles créés, modifiés, supprimés. ⚠️ Les `account*` servent aussi
  Fleet (comptes propriétaires, `OwnerController`) et Workforce (comptes agents,
  `DriverController`) : l'agent est l'objet de la ligne, pas son compte.
- Notifications : aucune. Le seul envoi est l'e-mail du lien de réinitialisation
  (`PasswordResetLinksMail`).

## Les autres domaines qu'il lit

- Booking et Content, dans `DeleteAdminUser` seulement : un administrateur qui a enregistré
  des réservations ou des témoignages ne se supprime pas (`USER_NOT_DELETABLE`).
- `User` porte les relations vers les domaines qui le lisent (`driver()` → Workforce, `vehicles()`/`vehicleContracts()` → Fleet,
  `fcmTokens()` → Notification, `bookings()` → Booking).
