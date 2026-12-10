# Announcement — la carte du domaine

Les communiqués : l'administration écrit un brouillon en Markdown, le cible (des profils, des
comptes choisis), y joint des fichiers, l'envoie, suit qui l'a lu, relance, ajoute des
destinataires, le duplique ou le retire ; les quatre espaces lisent les communiqués qu'ils ont
reçus. Spec : `docs/specs/2026-10-13-communiques-design.md`, complétée par
`docs/specs/2026-11-04-communiques-relance-ajout-design.md`.
Rangé et documenté le 2026-12-10, validé sur staging le même jour.

## Modèles (`Domain/Models`)

- `Announcement` — un communiqué (brouillon, envoyé, retiré), son ciblage (`target_profiles`,
  `target_user_ids`) et sa dernière relance ; alias `announcement`.
- `AnnouncementRecipient` — un destinataire, arrêté à l'envoi ou ajouté après : lecture, e-mail,
  relances.
- `AnnouncementAttachment` — une pièce jointe, rangée sur le disque `local` sous
  `announcements/{id}/`.

Enum : `Domain/Enums/AnnouncementStatus` (`draft`, `sent`, `withdrawn`). Rendu sans effet de
bord : `Domain/Rules/AnnouncementBody::toHtml()`, le Markdown rendu en HTML côté serveur, jamais
côté client.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`). Rédiger et suivre :
`draft-announcements` ; envoyer, relancer, ajouter, retirer : `send-announcements`, à
l'administrateur seul.

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/announcements` | `draft-announcements` | `ListAnnouncements` |
| POST | `/admin/announcements` | `draft-announcements` | `SaveAnnouncementDraft` (201) |
| POST | `/admin/announcements/recipients/preview` | `draft-announcements` | `PreviewAnnouncementRecipients` |
| GET | `/admin/announcements/recipients/search` | `draft-announcements` | `SearchAnnouncementUsers` |
| GET | `/admin/announcements/{announcement}` | `draft-announcements` | `ShowAnnouncement` |
| PUT | `/admin/announcements/{announcement}` | `draft-announcements` | `SaveAnnouncementDraft` |
| DELETE | `/admin/announcements/{announcement}` | `draft-announcements` | `DeleteAnnouncementDraft` (204) |
| POST | `/admin/announcements/{announcement}/attachments` | `draft-announcements` | `AddAnnouncementAttachment` (201, multipart) |
| GET | `/admin/announcements/{announcement}/attachments/{attachment}` | `draft-announcements` | `StreamAnnouncementAttachment` (fichier) |
| DELETE | `/admin/announcements/{announcement}/attachments/{attachment}` | `draft-announcements` | `RemoveAnnouncementAttachment` |
| GET | `/admin/announcements/{announcement}/recipients` | `draft-announcements` | `ListAnnouncementRecipients` |
| POST | `/admin/announcements/{announcement}/duplicate` | `draft-announcements` | `DuplicateAnnouncement` (201) |
| POST | `/admin/announcements/{announcement}/send` | `send-announcements` | `SendAnnouncement` |
| POST | `/admin/announcements/{announcement}/remind` | `send-announcements` | `RemindAnnouncement` |
| GET | `/admin/announcements/{announcement}/recipients/new` | `send-announcements` | `PreviewNewAnnouncementRecipients` |
| POST | `/admin/announcements/{announcement}/recipients` | `send-announcements` | `AddAnnouncementRecipients` |
| POST | `/admin/announcements/{announcement}/withdraw` | `send-announcements` | `WithdrawAnnouncement` |

Communiqués reçus (`routes/api/v1/announcements.php`, `token.fresh` + `auth:sanctum`, **ni
ability ni permission** : les quatre espaces s'en servent, la portée vient de la ligne
destinataire de l'utilisateur connecté) :

| Méthode | Chemin | Action |
| --- | --- | --- |
| GET | `/announcements` | `ListMyAnnouncements` |
| GET | `/announcements/unread-count` | `CountUnreadAnnouncements` |
| GET | `/announcements/{announcement}` | `ShowMyAnnouncement` (sur `ReadAnnouncement`) |
| GET | `/announcements/{announcement}/attachments/{attachment}` | `ReadAnnouncement` + `StreamAnnouncementAttachment` (fichier) |

⚠️ Les chemins `recipients/*` et `unread-count` sont déclarés AVANT `{announcement}`, contraint
aux uuid : sans quoi « recipients » serait pris pour un identifiant, et un identifiant mal formé
ferait échouer la requête dans PostgreSQL au lieu de répondre 404.

Les deux contrôleurs passent par `guard()` avec UN code chacun (`ANNOUNCEMENT_FAILED`,
`ANNOUNCEMENTS_READ_FAILED`), gardé tel quel au rangement : un code par opération changerait ce
que l'API sert en cas de panne. Les deux téléchargements restent hors garde, comme avant.

## Règles et pièges

- **Un brouillon seul** se modifie, reçoit ou perd des pièces, se supprime
  (`SaveAnnouncementDraft::assertDraft`, `409 ANNOUNCEMENT_NOT_DRAFT`).
- **L'envoi** arrête les destinataires (`ResolveAnnouncementRecipients`, la même règle que
  l'aperçu : le décompte affiché est celui qui part ; profil lu sur `users.profil`, jamais sur les
  rôles ; sans l'expéditeur), puis la remise part en tâche de fond.
- **Une pièce jointe** : PDF, JPEG, PNG ou WebP, 10 Mo, cinq au plus ; le type est lu dans le
  CONTENU (`mimetypes`). Règle et messages : `attachmentRules()` / `attachmentMessages()` du
  contrôleur d'administration. ⚠️ Toujours servie en téléchargement, au type enregistré, avec
  `nosniff` (`StreamAnnouncementAttachment`) : un fichier déposé ne doit jamais s'afficher comme
  une page.
- **Ouvrir** un communiqué reçu (`ReadAnnouncement`) : `404` s'il n'est pas reçu ou encore
  brouillon, `410 ANNOUNCEMENT_WITHDRAWN` s'il est retiré ; la première ouverture écrit `read_at`
  (une seule fois, même avec deux onglets) et marque lue sa notification. Télécharger une pièce
  vaut ouverture.

### Relance choisie, ajout, duplication (2026-11-04)

Transféré du CLAUDE.md :

- **Relance** (`POST /admin/announcements/{id}/remind`, `RemindAnnouncementData`) : sans `recipient_ids`, les
  non-lus actifs reçus depuis plus d'une heure (`remindable_unread_count`) — ⚠️ précision du 2026-12-10 : tous
  ceux de l'envoi d'origine le sont, l'heure n'écarte qu'une personne AJOUTÉE après l'envoi (`RemindAnnouncement`) ; avec, les lignes cochées, lues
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

### La remise (`Application/Jobs/DeliverAnnouncement`)

Par paquets de cinq destinataires ; la tâche ne garde que des identifiants et relit tout à la
remise. Une notification par destinataire, puis l'e-mail (`Application/Mail/AnnouncementMail`,
envoyé dans la tâche) à qui a une adresse et ne l'a pas refusé dans ses préférences. Un
communiqué retiré entre-temps n'est plus remis ; une relance dépassée par une plus récente ne
remet rien.

## Ce qu'il trace, qui il prévient

- `Application/Journal/AnnouncementJournal` (sur `ActivityJournal`), depuis le contrôleur et
  APRÈS la réussite : envoi, relance, ajout de destinataires, duplication, retrait, suppression
  d'un brouillon (préfixe `announcement.`).
- `Application/Notifications/AnnouncementNotifications` (sur `NotificationChannel`), appelée par
  la tâche de remise — jamais d'échec bruyant :

  | Événement | Destinataire |
  | --- | --- |
  | Communiqué envoyé, ou destinataires ajoutés | chaque destinataire (« Nouveau communiqué ») |
  | Communiqué relancé | les destinataires relancés (« Rappel : {titre} ») |

## Les autres domaines qu'il lit

- Identity : `User` (expéditeur, destinataires, recherche de comptes).
- Notification : `NotificationChannel`, `NotificationPreferencesData` (accord pour l'e-mail),
  `Notification` (la cloche marquée lue à l'ouverture).
- Audit : `ActivityJournal`, `ActivityEvent`.

Ce que les autres lisent de lui : Content (`AnnouncementBody`, pour rendre les définitions du
glossaire).
