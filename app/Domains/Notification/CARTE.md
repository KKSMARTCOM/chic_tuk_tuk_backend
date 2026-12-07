# Notification — la carte du domaine

La cloche de chaque compte (liste, lu / non lu, suppression), ses appareils enregistrés pour le
push et ses préférences ; et la plomberie d'envoi dont se servent tous les domaines. Les mêmes
routes servent les quatre profils. Rangé et documenté le 2026-12-07 (staging).

## Modèles (`Domain/Models`)

- `Notification` — une ligne de la cloche ; clé ENTIÈRE auto-incrémentée (seule exception aux
  uuid) ; `data` libre (`kind`, `booking_id`, `url`) ; portée `visible()` ; alias `notification`.
- `FcmToken` — un appareil enregistré (jeton FCM unique, compte, session) ; alias `fcm_token`.

## Routes

Compte (`routes/api/v1/notifications.php`, `token.fresh` + `auth:sanctum`, ni `abilities:` ni
`permission:` — tout compte connecté, la portée vient de `Auth::user()`) :

| Méthode | Chemin | Action |
| --- | --- | --- |
| GET | `/notifications` (`page`, `filter=unread`) | `ListNotifications` |
| PATCH | `/notifications/read-all` | `MarkNotificationRead::tout` |
| DELETE | `/notifications/read` | `DeleteNotifications::read` |
| GET | `/notifications/preferences` | `NotificationPreferencesData::fromUser` |
| PATCH | `/notifications/preferences` | `UpdateNotificationPreferences` |
| POST | `/notifications/devices` | `RegisterDevice` |
| DELETE | `/notifications/devices` | `ForgetDevice` |
| PATCH | `/notifications/{id}/read` | `MarkNotificationRead` |
| PATCH | `/notifications/{id}/unread` | `MarkNotificationRead::unread` |
| DELETE | `/notifications/{id}` | `DeleteNotifications::one` |

⚠️ L'ORDRE des routes compte : les chemins littéraux (`read-all`, `read`, `preferences`,
`devices`) avant `/{id}`, lui-même contraint aux entiers. La notification d'un autre compte
répond 404, jamais 403.

## Règles et pièges

### Notifications push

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

### L'état réel trouvé le 2026-09-21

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
`false` explicite désactive. `PushSender::acceptePush()` et
`NotificationPreferencesData::fromUser()` doivent rester d'accord là-dessus.

La préférence porte sur le **push seul** : la trace en base est écrite dans tous les cas,
pour que refuser les alertes système ne revienne pas à se priver de l'information dans
l'application.

**Les routes `/api/v1/notifications/*` ne portent ni `abilities:` ni `permission:`**, et
c'est délibéré : c'est toute l'application — agent, client, admin, propriétaire — qui est
installée et notifiée. La portée vient de `Auth::user()`, comme pour `/auth/me`.

⚠️ **`notifications.id` est un ENTIER auto-incrémenté**, seule exception aux uuid du
projet : la table date de janvier. Le front doit le typer en `number`.

### La liste des notifications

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

## La plomberie d'envoi

- `Application/PushSender` : la trace en base (toujours écrite), la préférence push lue à
  l'envoi (`acceptePush`), l'envoi FCM (kreait/laravel-firebase), la suppression des seuls
  jetons morts.
- `Application/NotificationChannel` : l'acheminement (`vers`, `versLesAdmins`, `versLesAgents`)
  et « jamais d'échec bruyant » (`sansCasser`).
- Qui est prévenu de quoi : un `{Domaine}Notifications` par domaine rangé
  (`BookingNotifications`) ; `Application/Notifier` garde provisoirement les événements des
  domaines pas encore rangés — pauses (Workforce), véhicules, contrats et préparation (Fleet),
  paiements, versements et fiches (Finance), communiqués (Announcement) — et disparaît avec le
  dernier. La table transverse reste dans le CLAUDE.md (« Qui est prévenu de quoi »).
- Purge : `app:purge-notifications` (`app/Console/Commands/PurgeNotifications.php`, 03:45).

## Ce qu'il trace

Rien : ni la cloche, ni les appareils, ni les préférences ne passent par le journal d'activité.
Les sessions, auxquelles chaque appareil est rattaché, apparaissent dans Identity
(`GET /auth/sessions`).

## Les autres domaines qu'il lit

- Identity : `User` (destinataire, `notification_preferences`, profil `driver` de la règle de
  visibilité) ; la session Sanctum en cours (`personal_access_token_id`), dont la révocation
  efface l'appareil en cascade.
- Booking : `bookings` et `BookingLifecycle::TERMINAL` dans `Notification::whereStaleBooking()`.
