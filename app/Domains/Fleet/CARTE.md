# Fleet — la carte du domaine

Le parc : les propriétaires et leurs comptes, les véhicules, les contrats propriétaire-véhicule
(« contrats propriétaires ») avec leurs réglages, la préparation d'un véhicule avant son premier
agent, l'affectation interne d'un agent de l'agence, les pauses et immobilisations d'un véhicule,
et ce qu'en voit le propriétaire. Rangé et documenté le 2026-12-08.

## Modèles (`Domain/Models`)

- `Vehicle` — un tricycle ; alias `vehicle`.
- `VehicleContract` — le contrat propriétaire-véhicule ; alias `vehicle_contract`.
- `VehicleContractTerm` — une durée proposée et son montant (réglages).
- `VehicleContractChargeDefaults` — les trois charges par défaut (réglages, une ligne).
- `VehiclePause` — une pause ou une immobilisation de véhicule ; alias `vehicle_pause`.
- `VehicleContractPreparationStep` — une étape de préparation d'un contrat en attente.
- `PreparationStepTemplate` — une étape de la liste par défaut (réglages).
- `InternalAssignment` — un agent de l'agence au volant, sans contrat agent.

Règles sans effet de bord (`Domain/Rules`) : `ContractTerms`, `InternalAssignmentRules`,
`PreparationSteps`, `RecentVehicleDays`, `VehicleContractRules`, `VehicleOwnerState`. Enums : `VehicleContractStatus`,
`VehiclePauseReason`.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/internal-assignments/available-drivers` | `edit-contracts` | `ListInternalAssignmentCandidates` |
| POST | `/admin/internal-assignments/{assignment}/end` | `edit-contracts` | `EndInternalAssignment` |
| GET | `/admin/filter-options/owners` | `view-owners` ou `view-vehicles` | `ListOwnerFilterOptions` |
| GET | `/admin/owners` | `view-owners` | `ListOwners` |
| POST | `/admin/owners` | `create-owners` | `CreateOwner` (201) |
| GET | `/admin/owners/available-vehicles` | `create-owners` ou `edit-owners` | `ListAvailableVehicles` |
| GET | `/admin/owners/{owner}` | `view-owners` | `ShowOwnerDetail` |
| PUT | `/admin/owners/{owner}` | `edit-owners` | `UpdateOwner` |
| DELETE | `/admin/owners/{owner}` | `delete-owners` | `DeleteOwner` (204) |
| GET | `/admin/owners/{owner}/dossier` | `view-owners` | `ShowOwnerDossier` |
| POST | `/admin/owners/{owner}/password` | `edit-owners` | `UpdateOwnerPassword` |
| POST | `/admin/owners/{owner}/toggle-status` | `edit-owners` + `manage-owner-accounts` | `SetOwnerStatus` |
| GET | `/admin/settings/preparation-steps` | `manage-business-settings` | `ShowPreparationStepSettings` |
| PUT | `/admin/settings/preparation-steps` | `manage-business-settings` | `UpdatePreparationStepSettings` |
| GET | `/admin/settings/vehicle-contracts` | `manage-business-settings` | `ShowVehicleContractSettings` |
| PUT | `/admin/settings/vehicle-contracts` | `manage-business-settings` | `UpdateVehicleContractSettings` |
| GET | `/admin/vehicle-contracts` | `view-contracts` | `ListVehicleContracts` |
| POST | `/admin/vehicle-contracts` | `create-contracts` | `CreateVehicleContract` (201) |
| GET | `/admin/vehicle-contracts/defaults` | `create-owners` ou `edit-owners` ou `create-contracts` ou `edit-contracts` | `ShowVehicleContractDefaults` |
| GET | `/admin/vehicle-contracts/{contract}` | `view-contracts` | `ShowVehicleContractDetail` |
| PUT | `/admin/vehicle-contracts/{contract}` | `edit-contracts` | `UpdateVehicleContract` |
| DELETE | `/admin/vehicle-contracts/{contract}` | `delete-contracts` | `DeleteVehicleContract` (204) |
| POST | `/admin/vehicle-contracts/{contract}/internal-assignments` | `edit-contracts` | `AssignInternalDriver` (201) |
| PATCH | `/admin/vehicle-contracts/{contract}/invested-amount` | `edit-contracts` | `UpdateInvestedAmount` |
| POST | `/admin/vehicle-contracts/{contract}/preparation-steps` | `edit-contracts` | `AddPreparationStep` |
| PATCH | `/admin/vehicle-contracts/{contract}/preparation-steps/{step}` | `edit-contracts` | `UpdatePreparationStep` |
| DELETE | `/admin/vehicle-contracts/{contract}/preparation-steps/{step}` | `edit-contracts` | `RemovePreparationStep` |
| GET | `/admin/vehicle-contracts/{contract}/preparation-steps/{step}/proof` | `view-contracts` | `FindPreparationProof` (fichier) |
| POST | `/admin/vehicle-contracts/{contract}/preparation-steps/{step}/proof` | `edit-contracts` | `AttachPreparationProof` (multipart) |
| DELETE | `/admin/vehicle-contracts/{contract}/preparation-steps/{step}/proof` | `edit-contracts` | `RemovePreparationProof` |
| POST | `/admin/vehicle-contracts/{contract}/settle` | `edit-contracts` | `SettleVehicleContract` |
| GET | `/admin/dashboard/vehicles` | `view-dashboard` et `view-vehicles` | `ListDashboardVehicles` |
| GET | `/admin/vehicles` | `view-vehicles` | `ListVehicles` |
| POST | `/admin/vehicles` | `create-vehicles` | `CreateVehicle` (201) |
| GET | `/admin/vehicles/{vehicle}` | `view-vehicles` | `ShowVehicleDetail` |
| PUT | `/admin/vehicles/{vehicle}` | `edit-vehicles` | `UpdateVehicle` |
| DELETE | `/admin/vehicles/{vehicle}` | `delete-vehicles` | `DeleteVehicle` (204) |

Les versements d'un contrat (`/admin/vehicle-contracts/{contract}/disbursements`) sont à Finance.

Propriétaire (`routes/api/v1/owner.php`, `abilities:owner`) — tout identifiant de véhicule passe
par `FindOwnedVehicle` : le véhicule d'un autre propriétaire répond 404, jamais 403 :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/owner/vehicles` | `view-own-vehicles` | `ListOwnerVehicles` |
| GET | `/owner/vehicles/{id}` | `view-own-contracts` | `ShowOwnerVehicle` |
| GET | `/owner/vehicles/{id}/pauses` | `view-own-leaves` | `ShowOwnerVehiclePauses` |
| GET | `/owner/vehicles/{id}/payment-list` | `view-own-payments` | `FindOwnedVehicle + ListOwnerVehiclePayments` (Finance) |
| GET | `/owner/vehicles/{id}/payments` | `view-own-payments` | `FindOwnedVehicle + BuildMonthlyPayoutRecap` (Finance) |
| GET | `/owner/vehicles/{id}/preparation-steps/{step}/proof` | `view-own-contracts` | `FindOwnerPreparationProof` (fichier) |

Les fiches et les versements d'un véhicule (`/owner/vehicles/{id}/statements`,
`/owner/vehicles/{id}/disbursements`) sont à Finance.

## Règles et pièges

Les listes paginées (`ListQuery`), la garde `GuardsInternalFailures` et les conventions de la
doc sont décrites dans CLAUDE.md, « API v1 » et « Documentation de l'API ». Le reste, repris du
CLAUDE.md :

### Le modèle Vehicle

- Tableau de bord : un contrat soldé dont l'agent roule encore reste montré comme en route (`settled`),
  puisqu'il génère toujours des paiements. Un jour ouvré sans paiement ni arrêt est `missing`, jamais
  « validé » : c'est une génération manquée.
- Relations : owner(), vehicleContracts(), activeVehicleContract(),
  driverContracts(), activeDriverContract(), pauses(), activePause()
- Méthode : isOnPause(), total_pause_days (accessor)

### Le modèle VehicleContract

- Colonnes : total_amount, monthly_payment, contract_months,
  unlimited_internet, spotify_premium, manager_remuneration,
  daily_amount, daily_tax (figés à la création, voir « Les réglages »),
  status (active/completed/cancelled)
- Accessors : total_paid, remaining_amount, surplus, progress_percentage, daily_net_amount

### Le modèle VehiclePause

- reason_type : agent_leave | agent_change | technical | accident | legal | other
- is_auto : true si créée automatiquement par pause agent

### L'espace propriétaire

**Espace propriétaire** (`routes/api/v1/owner.php`) : des lectures seulement, sous
`['token.fresh', 'auth:sanctum', 'abilities:owner']` + `permission:view-own-*`.

### Les propriétaires, les véhicules, les contrats propriétaires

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

### Les réglages des contrats véhicule (2026-09-29)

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

### La préparation d'un véhicule (2026-10-20)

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
- **Arrivée prévue (2026-12-09)** : tant que le contrat agent du véhicule est provisoire, l'étape
  d'arrivée porte `planned_on` (date prévue) sans être cochée ; les deux fronts la montrent cochée
  « Démarrage prévu le … ». Elle se coche à la confirmation du début (`ConfirmDriverContractStart`,
  domaine Workforce). Seuls les véhicules aux autres étapes toutes faites sont proposés à un agent.

### L'état d'un véhicule et de son agent (2026-10-21)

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
  IMMOBILISATION partout. `EndDriverContract` prévient le propriétaire (`FleetNotifications::vehicleImmobilized`,
  après la transaction) ; la liste admin porte `is_immobilized` (et `is_on_pause` faux) et le compteur
  `immobilized`, retiré de `paused`.

### La fin du contrat propriétaire aux cumuls (2026-10-12)

Voir `app/Domains/Finance/CARTE.md` : `SettleVehicleContract` est ici, la règle de ce qui revient
à l'agence est à Finance.

## Ce qu'il trace, qui il prévient

- `Application/Journal/FleetJournal` (sur `ActivityJournal`) : véhicules créés, modifiés,
  supprimés ; contrats propriétaires créés, activés, modifiés, montant investi corrigé, cumul
  atteint, soldés, supprimés ; affectations internes ; étapes de préparation (faite, redatée,
  décochée, ajoutée, renommée, retirée, preuve jointe ou retirée) ; réglages des durées et des
  étapes. Codes `vehicle.*` de l'enum `ActivityEvent` (`vehicle.contract_*`,
  `vehicle.preparation_*`). Les comptes propriétaires sont des comptes : leurs traces vont à
  `IdentityJournal`.
- `Application/Notifications/FleetNotifications` (sur `NotificationChannel`), mêmes règles que
  pour toutes les classes de notification — après la transaction, sans jamais échouer bruyamment :

  | Événement | Destinataire |
  | --- | --- |
  | Véhicule mis en pause / reprise | le propriétaire du véhicule |
  | Véhicule immobilisé (départ de l'agent, 2026-11-03) | le propriétaire du véhicule — « Véhicule immobilisé », date du premier jour sans agent, jamais le mot « pause » ni le motif du départ |
  | Reprise après l'annulation d'un départ | le propriétaire du véhicule |
  | Étape de préparation faite (passage « à faire » → « faite » seulement) | le propriétaire du véhicule |
  | Véhicule en service (premier agent d'un contrat en attente), contrat soldé | le propriétaire du véhicule |
  | Arrivée d'agent prévue, reportée, annulée (contrat agent provisoire, 2026-12-09) | le propriétaire du véhicule — la date seule, jamais le nom de l'agent |

## Les autres domaines qu'il lit

- Workforce : `Driver`, `DriverContract`, `LeaveRequest`,
  `SyncDriverAvailability`, `VehicleAssignmentRules`, `DriverContractStatus`.
- Finance : `BuildMonthlyPayoutRecap` et `ListOwnerVehiclePayments` (le récapitulatif et les
  paiements du propriétaire), `BuildDisbursementSummary`, les fiches, versements et paiements
  du dossier d'un propriétaire, `ContractMonthCalculator` et `ContractTargets` (fiche d'un
  contrat).
- Identity : `User` (comptes propriétaires), `IdentityJournal`.
- Notification : `NotificationChannel`.

Ce que les autres lisent de lui : Workforce (véhicules et contrats des agents ; les actions de
pause `CreateAgentLeavePause`, `ClosePause`, `CancelPause` et `EndVehiclePauseBeforeAgentStart`,
la mise en service `TakeOverVehicle`, `FleetNotifications`), Finance (contrats, véhicules,
`FleetJournal` pour le cumul atteint), Identity (véhicules et contrats d'un compte). Booking
n'importe rien de Fleet.
