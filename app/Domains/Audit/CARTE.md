# Audit — la carte du domaine

Qui a fait quoi : la plomberie commune des traces (`ActivityJournal`), le catalogue des codes
(`ActivityEvent`) et la lecture du journal par l'administrateur. Les traces elles-mêmes sont
écrites par le `{Domaine}Journal` de chaque domaine. Spec : `docs/specs/2026-12-04-architecture-et-doc-openapi-design.md` (§5.4).
Rangé le 2026-12-11, validé sur staging le même jour. **Non publié dans la doc OpenAPI** (décidé le 2026-12-11) : écran interne de
l'administrateur.

## Modèles

Aucun à lui : `Spatie\Activitylog\Models\Activity`, table `activity_log`.

- `Domain/Enums/ActivityEvent` — le catalogue des codes (120), leur libellé et leur groupe, lus par
  l'écran du journal. Stocké par sa VALEUR (`activity_log.event`).
- `Application/ActivityJournal` — la plomberie : `record()` (l'auteur : l'utilisateur de la
  requête, sinon « Système »), `changes()` (les seuls champs changés), `money()`.

## Route

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/activity-log` | `view-activity-log` | `ListActivityLog` → `ActivityLogPageData` |

Le contrôleur passe par `guard()` (`ACTIVITY_LOG_READ_FAILED`). Filtres et tris selon la convention
des listes (`ListQuery`) ; un tri ou un filtre hors liste est un `400 INVALID_LIST_QUERY`, une date
mal formée est ignorée, une ligne dont le code n'est plus au catalogue a `event_label` à `null`.

## Règles et pièges

Transféré du CLAUDE.md (« Le journal d'activité (2026-09-29) ») :

Qui a fait quoi : `spatie/laravel-activitylog`, table `activity_log` (migration fusionnée et
passée en UUID — le paquet publie des morphs entiers). Lecture par
`GET /admin/activity-log` (`view-activity-log`, l'administrateur seul), filtres `event`
(un code, ou un préfixe de groupe comme `booking.`), `without_logins` (sans le groupe `auth.`, pour le tableau de bord), `causer_id`, `subject_id`, `from`,
`to`, `search`. Purge nocturne des lignes de plus de 12 mois (`activitylog:clean`, 02:00).

**Tout passe par le journal de son domaine, sur `App\Domains\Audit\Application\ActivityJournal`**, une méthode par
événement, sur le modèle des classes de notification ; le catalogue des codes est l'enum `ActivityEvent`.
Un domaine rangé porte ses propres traces dans `Application/Journal/` (Booking :
`BookingJournal`, Finance : `FinanceJournal`, Fleet : `FleetJournal`, Workforce : `WorkforceJournal`, Announcement : `AnnouncementJournal`, Content : `ContentJournal`), qui s'appuient sur `ActivityJournal` pour l'enregistrement.
`ActivityJournal` ne porte plus que la plomberie (`record()`, `changes()`, `money()`) depuis le 2026-12-11.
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
l'API est désormais tracé** : un nouvel endpoint d'écriture appelle le journal de son domaine.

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

Les journaux de domaine (`Application/Journal/`) : `IdentityJournal`, `BookingJournal`,
`FinanceJournal`, `FleetJournal`, `WorkforceJournal`, `AnnouncementJournal`, `ContentJournal`. Les
méthodes `account*` vivent dans `IdentityJournal`.

## Ce qu'il trace, qui il prévient

Il ne trace rien en son nom (lire le journal n'est pas un geste tracé) et ne prévient personne.

## Les autres domaines qu'il lit

- Identity : `User` (l'auteur d'une trace).

Ce que les autres lisent de lui : tous les journaux de domaine s'appuient sur `ActivityJournal` et
`ActivityEvent`.
