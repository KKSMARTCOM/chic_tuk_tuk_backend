# Booking — la carte du domaine

Les courses : réserver (en ligne ou par l'administration), devis et tarifs, courses simples
et abonnements, parcours de l'agent (prendre, démarrer, terminer, annuler, rendre une
journée), inscription d'un abonnement, recherche de lieux. Rangé et documenté le 2026-12-06.

## Modèles (`Domain/Models`)

- `Booking` — une course : simple, retour, parent ou journée d'abonnement ; alias `booking`.
- `SubscriptionEnrollment` — l'inscription d'un abonnement, son jeton et sa pièce ; alias `subscription_enrollment`.
- `SubscriptionEnrollmentPerson` — une personne d'une inscription ; sans alias (aucune relation polymorphe).
- `PricingSettings` — les tarifs des courses, une ligne ; sans alias.
- `PopularPlace` — un lieu populaire de la recherche de lieux ; alias `popular_place`.
- `Zone`, `PromoCode` — tables héritées, relations de `Booking` ; alias `zone`, `promo_code`.

Règles sans effet de bord (`Domain/Rules`) : `BookingLifecycle`, `PriceCalculator`,
`SubscriptionCalendar` (fin d'abonnement, prochain jour permis — ex-`utils.php`),
`BookingEnd` (fin d'une réservation, pour les purges), `QuoteLines` (lignes du devis), `QuoteCalendar` (son calendrier de passage),
`EnrollmentAccess`, `Neighborhoods` (les quartiers du tableau de bord), `CompletionDate` (jour de fin, au Bénin), `OsmPlaceFilter`, `PlaceText`, `Terms`. Enums : `BookingStatus`,
`BookingKind`, `TripType`, `WeekDays`.

## Routes

Administration (`routes/api/v1/admin.php`, `abilities:admin`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/admin/dashboard` | `view-dashboard` | `BuildAdminDashboard` |
| GET | `/admin/dashboard/todo` | `view-dashboard` (puis celles de chaque dossier) | `BuildDashboardTodo` |
| GET | `/admin/dashboard/bookings` | `view-dashboard` et `view-bookings` | `ListDayBookings` |
| GET | `/admin/dashboard/subscriptions` | `view-dashboard` et `view-bookings` | `ListRenewableSubscriptions` |
| GET | `/admin/dashboard/trips` | `view-dashboard` et `view-bookings` | `BuildTrips` |
| GET | `/admin/dashboard/trips/path` | `view-dashboard` et `view-bookings` | `FindTripPath` |
| GET | `/admin/bookings` | `view-bookings` | `ListAdminBookings` |
| GET | `/admin/bookings/assignable-drivers` | `view-bookings` | `ListAssignableDrivers` |
| GET | `/admin/bookings/{booking}` | `view-bookings` | (dossier, `AdminBookingDetailData`) |
| GET | `/admin/bookings/{booking}/enrollment/id-document` | `view-bookings` | (fichier de la pièce) |
| POST | `/admin/bookings/quote` | `create-bookings` ou `edit-bookings` | `QuotePrice` |
| POST | `/admin/bookings` | `create-bookings` | `CreateAdminBooking` |
| POST | `/admin/bookings/{booking}/renew` | `create-bookings` et `edit-bookings` | `RenewSubscription` |
| GET | `/admin/bookings/{booking}/quote-document` | `view-bookings` | `ReadBookingQuote` (fichier) |
| POST | `/admin/bookings/{booking}/quote-document` | `create-bookings` ou `edit-bookings` | `GenerateBookingQuote` |
| POST | `/admin/bookings/{booking}/client-accepted` | `edit-bookings` | `AcceptQuoteByClient` |
| PUT | `/admin/bookings/{booking}` | `edit-bookings` | `UpdateAdminBooking` |
| POST | `/admin/bookings/{booking}/assign-driver` | `edit-bookings` | `AssignDriverToBooking` |
| POST | `/admin/bookings/{booking}/remove-driver` | `edit-bookings` | `RemoveDriverFromBooking` |
| POST | `/admin/bookings/{booking}/status` | `edit-bookings` | `ChangeBookingStatus` |
| POST | `/admin/bookings/{booking}/reopen` | `edit-bookings` | `ReopenCompletedBooking` |
| POST | `/admin/bookings/{booking}/transfer-subscription` | `edit-bookings` | `TransferSubscription` |
| POST | `/admin/bookings/{booking}/terminate-subscription` | `edit-bookings` | `TerminateSubscription` |
| PUT | `/admin/bookings/{booking}/enrollment` | `edit-bookings` | `CorrectEnrollment` |
| POST | `/admin/bookings/{booking}/enrollment/link` | `edit-bookings` | `RenewEnrollmentLink` |
| DELETE | `/admin/bookings/{booking}` | `delete-bookings` | `DeleteAdminBooking` |
| GET | `/admin/settings/pricing` | `manage-business-settings` | (lecture des tarifs) |
| PUT | `/admin/settings/pricing` | `manage-business-settings` | `UpdatePricingSettings` |
| GET | `/admin/settings/popular-places` | `manage-business-settings` | (liste) |
| POST | `/admin/settings/popular-places` | `manage-business-settings` | (contrôleur, `PopularPlacesCache`) |
| PUT | `/admin/settings/popular-places/{place}` | `manage-business-settings` | (contrôleur) |
| DELETE | `/admin/settings/popular-places/{place}` | `manage-business-settings` | (contrôleur) |

**La liste** (`ListAdminBookings`) lit les états `filter[state]` dans `BookingListState` (à venir, sans agent,
en attente du client, terminées, non effectuées) et rend leurs nombres, ainsi que les totaux de chaque jour de la
page, **du jour entier** (`counts`, `days`). « Sans agent » est la règle d'affectation (`BookingLifecycle::assignable`) :
ne pas la réécrire. Avec `compact=1`, la liste des agents n'est plus jointe.

Agent (`routes/api/v1/driver.php`, `abilities:driver`) :

| Méthode | Chemin | Permission | Action |
| --- | --- | --- | --- |
| GET | `/driver/bookings/available` | `view-bookings` | `ListAvailableBookings` |
| GET | `/driver/bookings/assigned` | `view-bookings` | `ListAssignedBookings` |
| GET | `/driver/bookings/history` | `view-bookings` | `ListBookingHistory` |
| GET | `/driver/dashboard` | `view-bookings` | `BuildDriverDashboard` |
| POST | `/driver/bookings/{id}/accept` | `edit-bookings` | `AcceptBooking` |
| POST | `/driver/bookings/{id}/start` | `edit-bookings` | `StartBooking` |
| POST | `/driver/bookings/{id}/complete` | `edit-bookings` | `CompleteBooking` |
| POST | `/driver/bookings/{id}/cancel` | `edit-bookings` | `CancelBooking` |
| POST | `/driver/bookings/{id}/revoke-subscription` | `edit-bookings` | `RevokeFromSubscription` |

Public (`routes/api/v1/public.php`, sans jeton, throttlé) :

| Méthode | Chemin | Garde | Action |
| --- | --- | --- | --- |
| GET | `/public/pricing/quote` | `throttle:public-quote` (60/min) | `QuotePrice` |
| GET | `/public/places` | `throttle:public-places` (120/min) | `SearchPlaces` |
| POST | `/public/bookings` | `throttle:public-bookings`, `turnstile` | `CreatePublicBooking` |
| GET | `/public/enrollments/{token}` | `throttle:public-enrollments` | `EnrollmentAccess` |
| POST | `/public/enrollments/{token}` | `throttle:public-enrollments` | `SubmitEnrollment` |

La doc OpenAPI (`/docs/api`, sections « Booking — Admin », « Booking — Agent » et
« Booking — Public ») détaille chaque route : paramètres, réponse, refus métier.
`BookingResponseShapeTest` fige le JSON des 37 routes (`tests/Fixtures/booking-responses/`).

Tâches planifiées : `app:expire-bookings` (`ExpireStaleBookings`),
`app:process-recurring-bookings` (`GenerateDueSubscriptionDays`),
`app:recover-missed-subscription-bookings`, `app:purge-enrollment-id-documents`, `app:purge-booking-quotes` — horaires
dans CLAUDE.md, « Scheduler ».

## Règles et pièges

`POST /public/bookings` derrière Turnstile, le prix déjà majoré de `PriceQuoteData` et la
convention des listes paginées (les réservations gardent leur enveloppe) sont décrits dans
CLAUDE.md, « API v1 ». Le reste :

### Le modèle Booking

- Colonnes clés : is_recurring, parent_booking_id, subscription_driver_id,
  trip_type (go/return), round_trip, return_time, week_days, circulation_days,
  remaining_days, next_recurring_date, subscription_end_date,
  is_revoked, revoked_at, expired_at, status (awaiting_client/pending/confirmed/in_progress/completed/cancelled/expired/missed ; `missed` : journée d'abonnement que personne n'a prise, rattrapée en fin d'abonnement)
- Accessors : is_subscription_parent, is_subscription_child, is_simple_return,
  subscription_label, subscription_index, commission_preview, driver_earning_preview
- Méthode : isVisibleToDriver(driverId)

### Les courses et les abonnements

#### Courses simples

- Course unique sans AR : status=pending, visible par tous
- Course unique avec AR : course aller créée + course retour cachée (subscription_driver_id=null)
- Quand agent accepte l'aller → subscription_driver_id=A sur la retour → visible par A seulement
- Course retour : is_simple_return = parent_booking_id non null + parentBooking.is_recurring=false

#### Abonnements

- Parent : is_recurring=true, whereNull(parent_booking_id)
- Enfants : is_recurring=false, whereNotNull(parent_booking_id), parentBooking.is_recurring=true
- Cron à 1h du matin, les jours de circulation de l'abonnement : crée J+1 depuis le parent
- ⚠️ **Les jours de circulation sont une LISTE** (`circulation_days`, JSON, 2026-12-17) : dimanche = 0
  … samedi = 6, rangés du lundi au dimanche, de un à sept jours (lun, mar, jeu, ven…). `CirculationDays`
  porte la table, le raccourci et le libellé ; `Booking::circulation()` la rend (à défaut la liste du code,
  à défaut tous les jours). `week_days` (`lun_ven`, `lun_sam`, `lun_dim`) n'est plus qu'un RACCOURCI,
  déduit de la liste par le modèle à chaque enregistrement (`null` pour des jours à la carte), et gardé
  pour les écrans qui ne lisent que lui ; un chemin qui n'écrit que le code reçoit sa liste. La migration
  a repris la liste de toutes les réservations qui avaient un code.
- ⚠️ **Recopier ou rendre une ligne passe par `storedCirculationDays()`**, jamais par la colonne brute :
  une ligne écrite par l'image précédente pendant le déploiement (ou après un retour arrière) n'a que son
  code, et la recopier avec une liste nulle effaçait aussi le code — la journée générée ou l'abonnement
  recréé par une annulation circulait alors tous les jours.
- ⚠️ **Pas de retour à l'image précédente après une réservation à la carte** : l'ancienne image ne lit que
  `week_days`, nul pour des jours à la carte, et y retombe sur « tous les jours » ; ses modifications ne
  touchent pas la liste, qui reprendrait le dessus au redéploiement. Les lister avant un retour :
  `select booking_number from bookings where circulation_days is not null and week_days is null;`.
- L'API reçoit `circulation_days` (1 à 7 entiers distincts de 0 à 6), ou encore l'ancien `week_days`
  (traduit ; la liste l'emporte si les deux arrivent) — `ValidatesCirculationDays`, partagé par la
  réservation publique et la création et la modification admin. Un premier jour hors de la liste ressort
  en 422 sur `pickup_date` en nommant les jours (« choisissez un lundi, mardi, jeudi ou vendredi »).
  Elle rend `circulation_days`, `circulation_days_label` et `week_days` (nul pour des jours à la carte).
- `upcoming_days` (fiche admin d'un parent) : les journées pas encore générées, date, numéro et
  rattrapage — `UpcomingSubscriptionDays`, qui suit pas à pas `GenerateNextSubscriptionDay` (un test
  les compare). Le numéro part des dates déjà faites (parent et filles), comme la grille : pendant les
  rattrapages `remaining_days` reste à 1. Vide pour un abonnement annulé, expiré, résilié ou au bout de ses journées.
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

#### AcceptBooking — Acceptation

- Vérifie isVisibleToDriver()
- Abonnement parent sans titulaire → subscription_driver_id=A + retour abonnement liée
- Course aller simple AR → subscription_driver_id=A sur la retour simple

#### CancelBooking — 3 cas

1. Enfant abonnement → cancelled + copie liée au titulaire (agent doit révoquer depuis disponibles)
2. Parent abonnement → cancelled + enfants pending annulés + recréation parent (+ retour cachée si AR)
3. Course unique → cancelled + recréation (+ gestion course retour si AR)

#### ListAvailableBookings(driverId)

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

#### Courses d'un agent

- Acceptées : `ListAssignedBookings` (`driver_id` = l'agent, statuts `confirmed` et
  `in_progress`, rien d'autre — aucune recomposition par `subscription_driver_id`).
- Historique : `ListBookingHistory`, paginé par 10.

### L'espace agent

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

### L'inscription d'un abonnement (2026-10-14)

Tout parent d'abonnement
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

### Le renouvellement d'un abonnement (2026-12-18)

`POST /admin/bookings/{booking}/renew` reçoit le corps de la création (`CreateAdminBookingData`) et rend
la fiche du NOUVEL abonnement (201). `BookingLifecycle::canRenewSubscription()` (`can_renew` sur la fiche) :
parent `completed` ou `missed`, plus rien à générer ni à rattraper, aucune fille `pending|confirmed`, pas
déjà renouvelé ; résilié compris, annulé ou expiré non. Sinon `409 BOOKING_NOT_RENEWABLE`.

Un corps d'un seul jour est refusé (422 sur `days`) : il créerait une course simple.

`RenewSubscription` mesure la distance AVANT de verrouiller la source (`CreateBooking` reprend une
`distance` fournie), puis, en une transaction, source verrouillée (`lockForUpdate`) : `CreateBooking`, puis
`renewed_from_id` (colonne UNIQUE, `nullOnDelete` : supprimer le nouveau rend l'ancien renouvelable), puis
l'agent titulaire par `AssignDriverToBooking` — un refus 404/409 (compte désactivé) laisse l'abonnement
sans agent, sans échouer —, puis `CopyEnrollment` si l'ancienne inscription est remplie : réponses,
personnes, et la pièce COPIÉE sous `enrollments/{nouvel id}/` (jamais partagée : chaque inscription a sa
purge), effacée si la transaction échoue ensuite. Pièce purgée ou absente : les réponses seules. La fiche
porte `renewed_from_id|number` et `renewal_id|number` (cherchés pour un abonnement principal seulement) ;
le journal note `booking.renewed`, sujet = le nouvel abonnement. Deux permissions : la route crée ET
affecte un agent.

### Le devis et l'attente du client (2026-12-28)

- **`awaiting_client`** (« En attente du client ») : `awaiting_client: true` à la création admin. L'aller ET
  son retour le portent ; aucun agent ne les voit, personne n'est notifié. `AcceptQuoteByClient` les passe
  `pending` et notifie une fois (`409 BOOKING_NOT_AWAITING_CLIENT`, `409 BOOKING_DATE_PASSED`, heure du
  Bénin). On peut modifier, annuler (le retour suit), pas affecter. Sans réponse, les deux expirent 24 h
  après le départ, sans rattrapage. Un renouvellement ignore le champ.
- ⚠️ **Avant un retour à l'image précédente**, accepter ou annuler ces réservations : elle ne connaît pas le
  statut. Les lister : `select booking_number from bookings where status = 'awaiting_client';`.
- **Le devis** (`BookingQuotePdf`, `QuoteLines`, gabarit `pdf/booking-quote`) partage logo, filigrane,
  police et pied de page avec la fiche de rémunération (`Shared/Pdf/BrandedPdf`, `pdf/partials`). Prix
  ENREGISTRÉS, jamais recalculés ; ⚠️ ni distance, ni commission, ni agent : il part au client.
- **Le calendrier de passage** (`QuoteCalendar`) suit sur une page à part, abonnements seulement : mois par
  mois, six par page, jusqu'à la date de fin enregistrée.
- Un fichier par réservation, `quotes/{id}-{aléa}.pdf` (disque privé), nom neuf à chaque génération. `quote_generated_at` nul : jamais généré ;
  posé sans fichier : effacé (`410 QUOTE_EXPIRED`, à générer à nouveau). Modifier la réservation l'efface
  et remet à « jamais généré » ; la supprimer aussi. `app:purge-booking-quotes` (03:35) l'efface 3 mois
  après `BookingEnd`, sauf abonnement renouvelé.
- Supprimer une réservation emporte aussi son retour annulé ou expiré que personne n'a pris.

### La recherche de lieux (2026-10-27)

Les fronts n'interrogent plus aucun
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

### Le prix des courses (réglages, 2026-09-29)

- **Le prix des courses** (`pricing_settings`, une ligne) : prix de base, prix au km,
  majoration horaire et sa plage sans majoration (bornes incluses). ⚠️ Le prix de base
  est AUSSI le minimum d'une course : `BASE_PRICE` et `MINIMUM_PRICE` valaient tous deux
  1 000 et ont fusionné — deux réglages distincts auraient permis qu'une course de 2 km
  coûte moins qu'une d'1 km. Une réservation garde son prix.

## Ce qu'il trace, qui il prévient

- `Application/Journal/BookingJournal` : réservations créées (admin, en ligne), modifiées,
  supprimées, accord du client, devis généré ou effacé, agent affecté ou retiré, statut changé, course rouverte, acceptée, démarrée,
  terminée, annulée, expirée (au nom du « Système »), journée rendue, abonnement transféré ou
  résilié ; inscription envoyée, corrigée, lien renouvelé, pièces purgées ; lieux populaires
  ajoutés, modifiés, retirés ; tarifs changés (les seules valeurs changées). Codes
  `booking.*` et `settings.popular_place_*`, `settings.pricing_*` de l'enum `ActivityEvent`.
- `Application/Notifications/BookingNotifications` (sur `NotificationChannel`), mêmes règles
  que pour toutes les classes de notification — après la transaction, sans jamais échouer bruyamment :

  | Événement | Destinataire |
  | --- | --- |
  | Nouvelle réservation | tous les agents (`data.kind = booking_available`), et les administrateurs |
  | Course acceptée / démarrée / terminée / annulée / révoquée | les administrateurs |
  | Course rouverte | l'agent de la course, lui seul |
  | Abonnement transféré | le nouvel agent titulaire |
  | Inscription reçue | les administrateurs |

## Les autres domaines qu'il lit

- Workforce : `Driver` (encore `App\Domains\Workforce\Domain\Models\Driver`) — disponibilité, courses en cours,
  `hasBlockingPreviousBookings()`, compte du titulaire.
- Finance : `CompleteBooking` injecte `RecordCommission` (commission et gain à la clôture) ;
  `ReopenCompletedBooking` défait la commission (`Commission`).
- Identity : `User` (client, administrateur, compte de l'agent).
- Notification : `NotificationChannel` ; `Notification::visible()` cache « course
  disponible » dès que la course est prise.
- Content : `Testimonial` et `TouristCircuit` portent une relation vers `Booking`.
