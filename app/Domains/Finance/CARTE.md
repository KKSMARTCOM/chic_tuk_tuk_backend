# Finance — la carte du domaine

L'argent : paiements des agents (saisis, générés chaque soir ou par période, validés, annulés),
commissions des courses, fiches de rémunération mensuelles des propriétaires et leur PDF,
versements faits aux propriétaires, et ce que voient de tout cela l'agent et le propriétaire.
Rangé et documenté le 2026-12-07.

## Modèles (`Domain/Models`)

- `Payment` — un paiement d'agent : contrat, commission, revenu d'abonnement ; alias `payment`.
- `Commission` — la commission d'une course terminée ; alias `commission`.
- `RemunerationStatement` — la fiche de rémunération d'un contrat propriétaire pour un mois ; alias `remuneration_statement`.
- `OwnerDisbursement` — un versement fait au propriétaire d'un contrat ; alias `owner_disbursement`.

Règles sans effet de bord (`Domain/Rules`) : `ContractMonthCalculator`, `ContractMonthCalendar`,
`ContractMonthFigures`, `MonthDays`, `ChargeLedger`, `StatementFigures`, `ContractTargets`,
`ContractPaymentPlanner`, `PaymentPlan`, `PlannedDay`, `EarningsPeriod`, `CollectionDate`,
`MonthSpan`. Enums : `FinanceMeasure`, `FinanceSeries`, `PaymentStatus`, `PaymentType`, `CommissionStatus`, `RemunerationStatementStatus`,
`DisbursementMethod`. Hors des actions : `ContractPaymentAnomalies`, `RemunerationStatementPdf`,
`StatementPdfFile`, la tâche en file `IssueRemunerationStatement`, les e-mails
`RemunerationStatementMail` et `DisbursementMail`.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/payments` | `view-payments` | `ListPayments` |
| GET | `/admin/payments/payable-drivers` | `create-payments` | `ListPayableDrivers` |
| GET | `/admin/payments/payable-drivers/{driver}/subscriptions` | `create-payments` | `ListDriverSubscriptionPaymentOptions` |
| GET | `/admin/payments/{payment}` | `view-payments` | `ShowPaymentDetail` |
| POST | `/admin/payments` | `create-payments` | `CreatePayment` (201) |
| PUT | `/admin/payments/{payment}` | `edit-payments` | `UpdatePayment` |
| POST | `/admin/payments/{payment}/validate` | `edit-payments` | `ValidatePayment` |
| PATCH | `/admin/payments/{payment}/collected-on` | `edit-payments` | `CorrectCollectionDate` |
| POST | `/admin/payments/{payment}/cancel` | `edit-payments` | `CancelPayment` |
| DELETE | `/admin/payments/{payment}` | `delete-payments` | `DeletePayment` (204) |
| POST | `/admin/payments/validate-batch` | `edit-payments` | `ValidatePaymentsBatch` |
| POST | `/admin/payments/cancel-batch` | `edit-payments` | `CancelPaymentsBatch` |
| DELETE | `/admin/payments/cancelled` | `purge-payments` | `PurgeCancelledPayments` |
| POST | `/admin/driver-contracts/{id}/payments/preview` | `create-payments` | `PlanDriverContractPayments` |
| POST | `/admin/driver-contracts/{id}/payments/generate` | `create-payments` | `GenerateDriverContractPayments` |
| GET | `/admin/dashboard/finance` | `view-dashboard`, puis chaque montant la sienne (`FinanceMeasure::allowedFor`) | `BuildFinanceOverview` |
| GET | `/admin/dashboard/finance/{measure}` | `view-dashboard`, puis celle du montant | `BuildFinanceDetail` |
| GET | `/admin/commissions` | `view-commissions` | `ListCommissions` |
| GET | `/admin/commissions/{commission}` | `view-commissions` | (fiche, `AdminCommissionData`) |
| POST | `/admin/commissions/{commission}/cancel` | `delete-commissions` | `CancelCommission` |
| GET | `/admin/remuneration-statements` | `view-remuneration-statements` | `ListRemunerationStatements` |
| GET | `/admin/remuneration-statements/{id}` | `view-remuneration-statements` | `ShowRemunerationStatement` |
| PATCH | `/admin/remuneration-statements/{id}` | `edit-remuneration-statements` | `UpdateRemunerationStatement` |
| POST | `/admin/remuneration-statements/generate` | `edit-remuneration-statements` | `GenerateRemunerationStatements` |
| POST | `/admin/remuneration-statements/{id}/validate` | `validate-remuneration-statements` | `ValidateRemunerationStatement` |
| POST | `/admin/remuneration-statements/{id}/send` | `validate-remuneration-statements` | `SendRemunerationStatement` |
| POST | `/admin/remuneration-statements/{id}/cancel` | `cancel-remuneration-statements` | `CancelRemunerationStatement` |
| DELETE | `/admin/remuneration-statements/cancelled` | `purge-remuneration-statements` | `PurgeCancelledStatements` |
| GET | `/admin/remuneration-statements/{id}/pdf` | `view-remuneration-statements` | `RenderRemunerationStatementPdf` (fichier, sans garde) |
| POST | `/admin/remuneration-statements/{id}/pdf` | `validate-remuneration-statements` | `RegenerateRemunerationStatementPdf` |
| GET | `/admin/vehicle-contracts/{contract}/disbursements` | `view-disbursements` | (`AdminDisbursementsData::forContract`) |
| POST | `/admin/vehicle-contracts/{contract}/disbursements` | `create-disbursements` | `RecordDisbursement` (multipart, 200) |
| GET | `/admin/disbursements/contracts` | `create-disbursements` | `ListDisbursableContracts` |
| PATCH | `/admin/disbursements/{disbursement}` | `edit-disbursements` | `UpdateDisbursement` (multipart, ou POST `_method=PATCH`) |
| POST | `/admin/disbursements/{disbursement}/cancel` | `edit-disbursements` | `CancelDisbursement` |
| GET | `/admin/disbursements/{disbursement}/proof` | `view-disbursements` | (fichier de la preuve) |

Agent (`routes/api/v1/driver.php`, `abilities:driver`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/driver/finance` | aucune (`abilities:driver`) | `BuildDriverFinanceOverview` |

Propriétaire (`routes/api/v1/owner.php`, `abilities:owner`) — la portée passe toujours par le
VÉHICULE du propriétaire, et tout ce qui n'est pas à lui répond 404, jamais 403 :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/owner/vehicles/{id}/statements` | `view-own-payments` | `ListOwnerVehicleStatements` |
| GET | `/owner/statements/{id}/pdf` | `view-own-payments` | `DownloadOwnerStatementPdf` (fichier) |
| GET | `/owner/vehicles/{id}/disbursements` | `view-own-payments` | `ShowOwnerDisbursements` |
| GET | `/owner/disbursements/{id}/proof` | `view-own-payments` | `FindOwnerDisbursementProof` (fichier) |
| GET | `/owner/earnings?from=&to=` | `view-own-payments` | `BuildOwnerEarnings` |

Le récapitulatif (`/owner/vehicles/{id}/payments`) et la liste des paiements
(`/owner/vehicles/{id}/payment-list`) sont servis par le contrôleur des véhicules de Fleet,
qui appelle `BuildMonthlyPayoutRecap` et `ListOwnerVehiclePayments`.

## Règles et pièges

Les listes paginées (`ListQuery`), la garde `GuardsInternalFailures` et les conventions de la
doc sont décrites dans CLAUDE.md, « API v1 » et « Documentation de l'API ». Les commandes
`app:generate-daily`, `app:generate-remuneration-statements`, `app:regenerate-remuneration-pdfs`,
`app:purge-remuneration-pdfs` et `app:audit-contract-payments`, et leur planification, restent
dans CLAUDE.md (« Commandes artisan », « Scheduler »). Le reste :

### Le modèle Payment

- Tableau de bord : ce que compte chaque montant et à quelle date s'écrit dans `ReadFinanceSeries` seul ;
  le jour d'encaissement est `CollectionDate` (un paiement dû avant octobre 2026 se lit au jour dû : la
  reprise avait mis partout la date de dernière modification). `ListDriverBalances` donne ce que doivent
  tous les agents, au même calcul que `BuildDriverSituation` ; un trop-payé y compte pour zéro.
- ⚠️ Une course terminée survit à son agent supprimé (`driver_id` vidé) : la liste des courses lui garde une
  ligne « Agent supprimé », sans quoi elle ne ferait plus le total.
- Colonnes : driver_id, vehicle_contract_id, driver_contract_id,
  payment_month, payment_type (commission/contract/bonus/other), net_amount, amount,
  status (pending/completed/cancelled/failed)
- Paiements journaliers auto via commande `app:generate-daily` (lun-ven, hors jours de pause ou d'immobilisation)

### Les commissions

**Les commissions** (`/admin/commissions*`, domaine `Finance`, P1) — liste, fiche,
annulation. ⚠️ **Une commission s'ANNULE, elle ne se supprime plus** (décidé le
2026-09-26) : elle reste visible et ne compte plus dans ce que l'agent doit. L'annulation
porte `delete-commissions`, réservée à l'administrateur ; la route Blade « destroy »
n'exigeait aucune permission et effaçait la ligne.

### Les paiements

**Les paiements** (`/admin/payments*`, domaine `Finance`, P2) — liste avec ses sept
compteurs, fiche, création, modification, validation, annulation, suppression. La fiche
porte la **situation de l'agent** (`BuildDriverSituation`, 2026-10-02) : commissions dues
et payées, paiements du contrat agent EN COURS (à défaut le dernier) — validés, en
attente, en retard —, et revenu d'abonnement ; le dossier agent porte la même.
`/admin/drivers/{driver}/payments` a été retirée ce jour-là : la liste filtrée par agent la
remplace, et les commissions se filtrent par agent et par statut (`active` = due). ⚠️ Le Blade n'exigeait **aucune** permission
sur la ressource, la validation ni l'annulation : `view-`, `create-`, `edit-` (qui couvre
validation et annulation) et `delete-payments`, la dernière réservée à l'administrateur.
La liste rend aussi le nombre de chaque état, le total filtré et les totaux de chaque jour de la
page, **du jour entier** (`counts`, `total`, `days`, 2027-01-01) ; avec `compact=1`, sans les sept
compteurs ni la liste des agents, que donne `/admin/filter-options/drivers`.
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

### C'est l'action sur un paiement qui est notifiée

⚠️ **C'est l'ACTION sur un paiement qui est notifiée, jamais sa création.** La création
est majoritairement automatique — `generateDailyPaymentForContract()` tourne chaque soir
du lundi au vendredi pour chaque contrat — et la notifier enverrait à chaque agent une
alerte quotidienne perpétuelle pour une écriture sur laquelle il n'a rien à faire. La
validation et l'annulation, elles, sont des gestes d'administrateur qui changent quelque
chose pour l'agent.

### Les gains et commissions

- Paiements : commission/driver_earning calculés à la completion, pas à la création

### Les chiffres mensuels d'un contrat (2026-09-30)

`ContractMonthCalculator` (`app/Domains/Finance/Domain/Rules`) est le SEUL endroit où se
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

### Les fiches de rémunération (2026-09-30)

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

### La réparation du tricycle (2026-11-09)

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

### La reconstitution des fiches (2026-10-01)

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
  (`edit-payments`, silencieuse par défaut). Un lot refusé nomme les paiements en cause
  (`payment_ids`), que l'écran retire de la sélection ; avec `pending_ids` (ceux qu'il montrait en
  attente), l'annulation refuse celui qu'un collègue vient de valider : `PAYMENT_STATUS_CHANGED`.
  ⚠️ **La liste masque les paiements annulés
  par défaut** ; `filter[status]=cancelled` les montre, et
  `DELETE /admin/payments/cancelled` (`purge-payments`, l'administrateur seul) vide les
  paiements de CONTRAT annulés — rejouer le seeder après déploiement. Avec `payment_ids`
  (2026-11-03), seulement la sélection, tout ou rien : `409 PAYMENT_NOT_FOUND`, ou
  `PAYMENT_NOT_CANCELLED` pour un paiement non annulé ou une commission.
- **Saisie manuelle** d'un paiement de contrat : `driver_contract_id` (contrat même terminé)
  et `payment_month` = mois de la date. Avant, ces paiements naissaient sans mois et
  n'entraient dans aucune fiche.

### Le récapitulatif du propriétaire, fusionné avec les fiches (2026-09-30)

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

### Le versement au propriétaire (2026-10-22)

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
- **Notification** (`FinanceNotifications::disbursementRecorded`) seulement si `paid_on ≥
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

### Les gains du propriétaire, tous véhicules (2026-12-08)

`GET /owner/earnings?from=Y-m-d&to=Y-m-d` → `BuildOwnerEarnings`, le tableau de bord du propriétaire.
- **Ses contrats seulement** (en cours ou soldés) : un véhicule qui a changé de mains ne montre pas
  l'argent de l'ancien propriétaire. Véhicules triés par immatriculation ; chaque montant est un
  tableau dans l'ordre de `vehicles`.
- **La courbe** (`months`, 2026-12-21) : un `OwnerEarningsMonthData` par mois touché, borné à la
  période — `collected` (paiements de contrat validés, `forOwner()`, par `payment_date`), `net` (solde
  dû des fiches validées, estimation du mois en cours ou d'un mois en relecture, `null` sans chiffre ;
  `net_estimate` le signale) et `disbursed` (versements enregistrés, par `paid_on`). Elle s'ouvre sur le
  mois d'avant la période, lu en entier (`lead`, `EarningsPeriod::leadMonth`), quand un contrat courait
  déjà : il ne compte dans aucun cumul, et « Depuis le début » n'en a pas. Le jour par jour du matin du
  21/12 a été abandonné : les paiements d'un même contrat ont tous le même montant, la courbe était plate.
- **Les cumuls de chaque véhicule** (2026-12-21) : `collected`, `net_validated` (fiches validées des
  mois touchés, lues dans `BuildMonthlyPayoutRecap`, chaque mois EN ENTIER), `net_estimate` (mois
  touchés sans fiche validée : l'estimation du mois en cours du récapitulatif, et pour un mois clos en
  relecture `BuildStatementFigures(…, ownerEstimate: true)`, le même calcul — décidé le 2026-12-21 :
  le tableau de bord affiche un « net estimé »), `disbursed` (versements enregistrés, par `paid_on`)
  et `outstanding` (`BuildDisbursementSummary::perContract` sur SES contrats, à ce jour, jamais négatif).
- **Les totaux** sont la somme des véhicules : un véhicule trop versé ne retranche rien au dû des
  autres. `collected_previous` (même longueur, juste avant) vaut `null` si elle commence avant le
  premier contrat. Fiches masquées : charges, net, estimé, versé et dû à `null`.
- `422` : jour manquant ou mal écrit, période à l'envers, après aujourd'hui (jour du Bénin), plus de
  trois ans. Instantané `owner-earnings`.

### La fin du contrat propriétaire aux cumuls (2026-10-12)

Spec : `docs/specs/2026-10-12-fin-aux-cumuls-design.md`. ⚠️ **Ce qui revient à l'agence
s'écrit à DEUX endroits qui doivent rester d'accord** : `Payment::scopeForOwner()` (SQL, ce
que voit le propriétaire) et `Payment::isAgency()` (l'étiquette « Agence » de l'admin). Sur un
contrat soldé : daté après la fin, ou — du dernier mois — laissé hors de la fiche finale
(encore en attente, ou encaissé après elle, réglé le 2026-10-20). Un contrat soldé ne change
plus de statut par le formulaire.

## Ce qu'il trace, qui il prévient

- `Application/Journal/FinanceJournal` : paiements créés, modifiés, validés, annulés,
  supprimés, validés ou annulés en groupe, annulés vidés ; générations du soir (une ligne par
  passage, au nom du « Système ») et par période ; commissions annulées ; versements
  enregistrés, corrigés, annulés ; fiches générées, validées, envoyées ou renvoyées, annulées,
  vidées. Codes `payment.*` (versements compris : `payment.disbursement_*`) et
  `remuneration_statement.*` de l'enum `ActivityEvent`. Le cumul d'un contrat atteint à la
  validation d'une fiche est tracé par `FleetJournal`.
- `Application/Notifications/FinanceNotifications` (sur `NotificationChannel`), mêmes règles
  que pour toutes les classes de notification — après la transaction, sans jamais échouer bruyamment :

  | Événement | Destinataire |
  | --- | --- |
  | Paiement validé / annulé (un par un, ou en groupe avec `notify_drivers`) | l'agent concerné, lui seul |
  | Versement enregistré (2026-10-22) | le propriétaire du contrat, s'il l'est encore du véhicule — seulement si `paid_on ≥ REMUNERATION_DISBURSEMENT_NOTIFY_FROM` (absent : jamais) et fiches visibles ; ni correction ni annulation. Dans les mêmes conditions, l'e-mail `DisbursementMail` (2026-10-26), preuve jointe s'il y en a une |
  | Fiche de rémunération émise / annulée | le propriétaire du véhicule (pas pour une fiche validée sans envoi) |
  | Cumul du contrat atteint, contrat à solder | les administrateurs |

## Les autres domaines qu'il lit

- Fleet : `VehicleContract` (montants journaliers figés, cumuls, fin aux cumuls), `Vehicle`
  et son propriétaire, `VehiclePause` (jours d'immobilisation et pauses `agent_leave`).
- Workforce : `Driver`, `DriverContract`, `LeaveRequest` (jours de pause du calendrier).
- Booking : `RecordCommission` est appelée par `CompleteBooking` (commission et gain à la
  clôture), défaite par `ReopenCompletedBooking` ; le revenu d'abonnement lit les courses.
- Identity : `User` (agent, propriétaire, administrateur qui valide).
- Notification : `NotificationChannel`.

Ce que les autres lisent de lui : Fleet (récapitulatif et paiements du propriétaire, dossier
d'un propriétaire, détail d'un contrat), Workforce (situation de l'agent dans son dossier,
reconduction d'un contrat).
