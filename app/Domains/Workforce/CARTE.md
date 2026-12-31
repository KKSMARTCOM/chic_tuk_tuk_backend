# Workforce — la carte du domaine

Les agents : leurs comptes vus de l'administration, leurs contrats agents (création avec l'agent,
début provisoire puis confirmé, modification, fin, réouverture), leurs pauses (demandées par
l'agent, approuvées, posées ou saisies par l'administration, corrigées, clôturées) et leur solde.
Rangé et documenté le 2026-12-10, validé sur staging le même jour.

## Modèles (`Domain/Models`)

- `Driver` — un agent, rattaché à un compte `User` de profil `driver` ; alias `driver`.
- `DriverContract` — un contrat agent, sur un véhicule et son contrat propriétaire ; alias
  `driver_contract`.
- `LeaveRequest` — une pause d'agent (demande, en cours, terminée, refusée) ; alias `leave_request`.

Règles sans effet de bord (`Domain/Rules`) : `DriverContractRules`, `LeaveBalance`,
`VehicleAssignmentRules`. Enums : `DriverContractStatus`, `DriverContractEndReason`, `LeaveStatus`.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/dashboard/drivers` | `view-dashboard` et `view-drivers` | `ListDashboardDrivers` |
| GET | `/admin/filter-options/drivers` | `view-drivers`, `view-bookings`, `view-payments` ou `view-commissions` | `ListDriverFilterOptions` |
| GET | `/admin/drivers` | `view-drivers` | `ListDrivers` |
| GET | `/admin/drivers/{driver}` | `view-drivers` | `ShowDriverDetail` |
| GET | `/admin/drivers/owners-for-new-contract` | `create-drivers` ou `edit-drivers` | `ListOwnersForNewContract` |
| GET | `/admin/drivers/owners-for-renewal` | `create-drivers` ou `edit-drivers` | `ListOwnersForRenewal` |
| POST | `/admin/drivers` | `create-drivers` | `CreateDriver` |
| PUT, PATCH | `/admin/drivers/{driver}` | `edit-drivers` | `UpdateDriver` |
| POST | `/admin/drivers/{driver}/password` | `edit-drivers` | `UpdateDriverPassword` |
| POST | `/admin/drivers/{driver}/toggle-status` | `manage-driver-accounts` | `ToggleDriverStatus` |
| DELETE | `/admin/drivers/{driver}` | `delete-drivers` | `DeleteDriver` |
| GET | `/admin/driver-contracts` | `view-contracts` | `ListDriverContracts` |
| GET | `/admin/driver-contracts/{contract}` | `view-contracts` | `ShowDriverContractDetail` |
| GET | `/admin/driver-contracts/assignable-vehicles` | `edit-contracts` | `ListAssignableVehicles` |
| PUT | `/admin/driver-contracts/{contract}` | `edit-contracts` | `UpdateDriverContract` |
| POST | `/admin/driver-contracts/{contract}/end` | `edit-contracts` | `EndDriverContract` |
| POST | `/admin/driver-contracts/{contract}/confirm-start` | `edit-contracts` | `ConfirmDriverContractStart` |
| POST | `/admin/driver-contracts/{contract}/postpone-start` | `edit-contracts` | `PostponeDriverContractStart` |
| POST | `/admin/driver-contracts/{contract}/reopen` | `reopen-driver-contracts` | `ReopenDriverContract` |
| DELETE | `/admin/driver-contracts/{contract}` | `delete-contracts` | `DeleteDriverContract` |
| GET | `/admin/leaves` | `view-leaves` | `ListDriverLeaveSummaries` |
| GET | `/admin/leaves/{driver}` | `view-leaves` | `ShowDriverLeaveDetail` |
| GET | `/admin/leave-requests` | `view-leave-requests` | `ListPendingLeaveRequests` |
| POST | `/admin/leave-requests/{leave}/approve` | `approve-leave-requests` | `ApproveLeaveRequest` |
| POST | `/admin/leave-requests/{leave}/reject` | `reject-leave-requests` | `RejectLeaveRequest` |
| POST | `/admin/drivers/{driver}/leaves/ongoing` | `create-leaves` | `AddOngoingLeave` |
| POST | `/admin/drivers/{driver}/leaves/historical` | `create-historical-leaves` | `AddHistoricalLeave` |
| PATCH | `/admin/leaves/{leave}/end` | `edit-leaves` | `EndLeave` |
| PATCH | `/admin/leaves/{leave}/historical` | `edit-leaves` | `UpdateHistoricalLeave` |
| PATCH | `/admin/leaves/{leave}/ongoing` | `edit-leaves` | `UpdateOngoingLeave` |
| DELETE | `/admin/leaves/{leave}` | `delete-leaves` | `DeleteLeave` |

Espace agent (`routes/api/v1/driver.php`, `abilities:driver`, sans permission — voir plus bas) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/driver/leaves` | — | `FindCurrentDriver` + `ListDriverLeaves` |
| POST | `/driver/leaves` | — | `FindCurrentDriver` + `RequestLeave` |

La génération des paiements d'un contrat agent (`/admin/driver-contracts/{id}/payments/*`) est à
Finance.

## Règles et pièges

Les listes paginées (`ListQuery`), la garde `GuardsInternalFailures` et les conventions de la
doc sont décrites dans CLAUDE.md, « API v1 » et « Documentation de l'API ». Le reste, repris du
CLAUDE.md :

### Le modèle Driver

- Relations : driverContracts(), activeDriverContract(), currentVehicle()
- Colonnes : failed_login_attempts, locked_until, last_failed_login (sur User)

### Le modèle DriverContract

- Relations : driver(), vehicle(), vehicleContract(), leaveRequests(), payments(), vehiclePauses()
- Accessors : months_elapsed, accrued_leave_days, used_leave_days, available_leave_days, total_paid
- Méthode : isActive()

### Le modèle LeaveRequest

- Colonnes : driver_id, driver_contract_id, dates (array), rejection_reason,
  status (pending/ongoing/completed/rejected — « approved » a été retiré par la migration
  2026_08_12_220013 : une demande acceptée passe directement à `ongoing`)

### Les contrats agents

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

### Les pauses, vues de l'administration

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
zéros. `App\Domains\Workforce\Domain\Rules\LeaveBalance` porte la formule, paramétrée par le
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

### Les pauses de l'agent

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

### La date de début provisoire (2026-12-09)

Spec : `docs/specs/2026-12-09-date-de-debut-provisoire-design.md`. Un contrat agent naît PROVISOIRE (`start_confirmed_at` null, statut `active`) : aucun paiement, ni fin, ni pause, ni paiement manuel (`409 DRIVER_CONTRACT_NOT_STARTED`, `LEAVE_CONTRACT_NOT_STARTED`) ; seuls les véhicules aux étapes faites sont proposés, et l'arrivée paraît cochée « Démarrage prévu le … » sans l'être.
- `POST /admin/driver-contracts/{id}/confirm-start` (`ConfirmDriverContractStart`) fait ce que faisait l'arrivée d'un agent (fin de pause, reprise du véhicule, disponibilité) et génère les jours passés depuis la date réelle — jamais future, jamais avant l'ajout de l'agent, jamais dans un mois à fiche validée ; le jour même aussi à partir de 23:00 au Bénin.
- La date PRÉVUE n'est jamais passée (création, édition, reconduction, modification, report). `POST …/postpone-start` reporte et prévient le propriétaire ; supprimer un contrat provisoire lui annonce l'arrivée annulée. Le propriétaire ne voit jamais le nom de l'agent.
- ⚠️ Les commissions des courses de l'agent provisoire se rattachent à son contrat (`CreatePayment`) : pour un contrat provisoire, seuls une pause ou un paiement de CONTRAT verrouillent (`DriverContractRules::hasHistory`, `contract_payments_count`) ; supprimé, il les laisse détachées.
- Les contrats d'avant la migration sont effectifs (`start_confirmed_at` = `created_at`), et la colonne vaut l'instant par défaut : l'image précédente crée des contrats effectifs. ⚠️ Un retour arrière impose de confirmer ou de supprimer d'abord les contrats provisoires, que l'ancienne image paierait. `DriverContract::scopeEffective()` filtre la génération du soir.
- Rappel aux administrateurs chaque matin tant que la date prévue est passée (`app:remind-overdue-provisional-starts`).

### Pièges des pauses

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

## Ce qu'il trace, qui il prévient

- `Application/Journal/WorkforceJournal` (sur `ActivityJournal`) : contrats agents modifiés,
  terminés, rouverts, supprimés, début confirmé ou reporté ; pauses demandées, validées,
  refusées, terminées, saisies, corrigées, supprimées, et leur démarrage planifié (au nom du
  « Système »). Les comptes agents sont des comptes : leurs traces (création, modification,
  statut, mot de passe, suppression) vont à `IdentityJournal`, sur l'objet `driver`.
- `Application/Notifications/WorkforceNotifications` (sur `NotificationChannel`), mêmes règles
  que pour toutes les classes de notification — après la transaction, sans jamais échouer bruyamment :

  | Événement | Destinataire |
  | --- | --- |
  | Demande de pause déposée | les administrateurs |
  | Pause validée / refusée | l'agent concerné |
  | Début d'un contrat agent provisoire à confirmer (date prévue passée, chaque matin) | les administrateurs |

  Les avis au propriétaire (véhicule en pause, arrivée d'agent prévue, reportée, annulée, reprise
  après réouverture) partent par `FleetNotifications`.

## Les autres domaines qu'il lit

- Fleet : `Vehicle`, `VehicleContract`, `VehiclePause`, l'affectation interne
  (`InternalAssignment`), `PreparationSteps`, les actions de pause `CreateAgentLeavePause`,
  `ClosePause`, `CancelPause`, `EndVehiclePauseBeforeAgentStart`, la mise en service
  `TakeOverVehicle`, `FleetNotifications`.
- Finance : `Payment`, `Commission`, `RemunerationStatement` ; `BuildDriverSituation`,
  `SummarizeDriverCommissions`, `ComputeDriverSubscriptionRevenue` (dossier d'un agent),
  `GenerateDriverContractPayments` (les jours passés, à la confirmation du début),
  `ContractTargets`.
- Booking : `Booking`, `BookingStatus` — les statistiques et les dernières courses du dossier
  d'un agent.
- Identity : `User` (comptes agents), `IdentityJournal`.
- Notification : `NotificationChannel`.

Ce que les autres lisent de lui : Fleet (`Driver`, `DriverContract`, `LeaveRequest`,
`SyncDriverAvailability`, `VehicleAssignmentRules`, `DriverContractStatus`), Finance (contrats
agents et agents des paiements, des commissions et des fiches), Booking (l'agent d'une course,
sa disponibilité), Identity (la fiche agent d'un compte).
