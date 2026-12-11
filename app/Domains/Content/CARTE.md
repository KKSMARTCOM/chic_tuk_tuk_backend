# Content — la carte du domaine

Le glossaire des propriétaires : l'administrateur écrit les termes et leurs définitions en
Markdown, le propriétaire lit les termes visibles. Le domaine garde aussi des contenus anciens,
sans route. Spec : `docs/specs/2026-10-30-glossaire-proprietaire-design.md`.
Rangé et documenté le 2026-12-11, validé sur staging le même jour.

## Modèles (`Domain/Models`)

- `GlossaryTerm` — un terme du glossaire : `term`, `term_key` (sans casse ni accents, posé à
  l'enregistrement par `keyOf()`), `definition` en Markdown, `is_visible` ; alias `glossary_term`.
- `FaqSection`, `FaqEntry` — la FAQ remplacée par le glossaire le 2026-10-30, gardée pour le
  retour arrière et les lignes du journal ; aucune route ; alias `faq_section`, `faq_entry`.
- `Testimonial` — un témoignage de client, lu par `Booking` et `User` (et par `DeleteAdminUser`) ;
  aucune route ; alias `testimonial`.
- `TouristCircuit` — un circuit touristique, lu par `Booking` ; aucune route ; alias
  `tourist_circuit`.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`), sous `manage-business-settings`
(l'administrateur seul). Chaque route rend le glossaire entier (`AdminGlossaryData`, par
`ShowAdminGlossary`), écritures comprises, en `200`.

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/glossary` | `manage-business-settings` | `ShowAdminGlossary` |
| POST | `/admin/glossary/terms` | `manage-business-settings` | `CreateGlossaryTerm` |
| PATCH | `/admin/glossary/terms/{term}` | `manage-business-settings` | `UpdateGlossaryTerm` |
| DELETE | `/admin/glossary/terms/{term}` | `manage-business-settings` | `DeleteGlossaryTerm` |

Propriétaire (`routes/api/v1/owner.php`, `abilities:owner`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/owner/glossary` | `view-own-contracts` | `ListOwnerGlossary` |

Les règles de validation sont sur le contrôleur d'administration (`storeRules()`,
`updateRules()`, `MESSAGES`), lues aussi par la doc (`#[BodyFromRules]`). L'administration passe
par `guard()` avec UN code pour ses 4 routes, lecture comprise (`ADMIN_GLOSSARY_WRITE_FAILED`),
gardé tel quel au rangement ; le propriétaire a le sien (`OWNER_GLOSSARY_READ_FAILED`).

## Règles et pièges

Transféré du CLAUDE.md (« Le glossaire propriétaire (2026-10-30) ») :

Il remplace la FAQ du 2026-10-22, domaine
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

Précisions du rangement (2026-12) :

- **La modification n'exige aucun champ** (`sometimes`) : « Tout montrer » n'envoie que
  `is_visible`. Garder son propre terme, à la casse près, n'est pas un doublon (l'unicité exclut
  le terme modifié).
- Les espaces autour du terme sont retirés à l'enregistrement, et l'unicité les ignore.
- Un terme inconnu est un `404` AVANT toute validation.

## Ce qu'il trace, qui il prévient

- `Application/Journal/ContentJournal` (sur `ActivityJournal`), depuis le contrôleur et APRÈS la
  réussite : ajout, modification du texte, terme montré ou masqué, suppression (codes
  `settings.glossary_term_*`), jamais le texte d'une définition.
- Il ne prévient personne.

## Les autres domaines qu'il lit

- Announcement : `AnnouncementBody` (le rendu du Markdown en HTML sûr).
- Audit : `ActivityJournal`, `ActivityEvent`.

Ce que les autres lisent de lui : Booking (`Testimonial`, `TouristCircuit`) et Identity
(`Testimonial`, depuis `User` et `DeleteAdminUser`).
