<?php

namespace App\Domains\Announcement\Presentation\Api\V1\Admin;

use App\Domains\Announcement\Application\Actions\AddAnnouncementAttachment;
use App\Domains\Announcement\Application\Actions\AddAnnouncementRecipients;
use App\Domains\Announcement\Application\Actions\DeleteAnnouncementDraft;
use App\Domains\Announcement\Application\Actions\DuplicateAnnouncement;
use App\Domains\Announcement\Application\Actions\ListAnnouncementRecipients;
use App\Domains\Announcement\Application\Actions\ListAnnouncements;
use App\Domains\Announcement\Application\Actions\PreviewAnnouncementRecipients;
use App\Domains\Announcement\Application\Actions\PreviewNewAnnouncementRecipients;
use App\Domains\Announcement\Application\Actions\RemindAnnouncement;
use App\Domains\Announcement\Application\Actions\RemoveAnnouncementAttachment;
use App\Domains\Announcement\Application\Actions\SaveAnnouncementDraft;
use App\Domains\Announcement\Application\Actions\SearchAnnouncementUsers;
use App\Domains\Announcement\Application\Actions\SendAnnouncement;
use App\Domains\Announcement\Application\Actions\ShowAnnouncement;
use App\Domains\Announcement\Application\Actions\StreamAnnouncementAttachment;
use App\Domains\Announcement\Application\Actions\WithdrawAnnouncement;
use App\Domains\Announcement\Application\Data\AddAnnouncementRecipientsData;
use App\Domains\Announcement\Application\Data\AdminAnnouncementData;
use App\Domains\Announcement\Application\Data\AdminAnnouncementPageData;
use App\Domains\Announcement\Application\Data\AnnouncementDuplicateData;
use App\Domains\Announcement\Application\Data\AnnouncementRecipientPageData;
use App\Domains\Announcement\Application\Data\AnnouncementUserData;
use App\Domains\Announcement\Application\Data\PreviewRecipientsData;
use App\Domains\Announcement\Application\Data\RecipientPreviewData;
use App\Domains\Announcement\Application\Data\RemindAnnouncementData;
use App\Domains\Announcement\Application\Data\SaveAnnouncementData;
use App\Domains\Announcement\Application\Journal\AnnouncementJournal;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Shared\Http\ApiDocs\Created;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Les communiqués, côté administration (2026-10-13). */
#[Group('Announcement — Admin')]
final class AnnouncementController
{
    use GuardsInternalFailures;

    private const WHAT = 'l\'opération sur un communiqué';

    private const MESSAGE = 'L\'opération sur le communiqué a échoué. Réessayez.';

    private const CODE = 'ANNOUNCEMENT_FAILED';

    public function __construct(
        private readonly AnnouncementJournal $journal,
        private readonly ShowAnnouncement $show,
    ) {}

    /**
     * Lister les communiqués.
     *
     * Brouillons, envoyés et retirés, avec le nombre de destinataires et de lecteurs de chacun.
     */
    #[QueryParameter('filter[status]', 'Un de `draft`, `sent`, `withdrawn`.', type: 'string')]
    #[QueryParameter('sort', 'Un de `created_at`, `sent_at` ; `-` devant pour l\'ordre décroissant. Par défaut `-created_at`.', type: 'string', default: '-created_at')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Communiqués par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListAnnouncements $list): AdminAnnouncementPageData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list($request->query()));
    }

    /**
     * Le détail d'un communiqué.
     *
     * Le texte en Markdown (`body`) et rendu en HTML par le serveur (`body_html`), le ciblage,
     * les pièces jointes, les compteurs de lecture et la dernière relance.
     */
    public function show(Request $request, string $announcement): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => ($this->show)($announcement));
    }

    /**
     * Écrire un brouillon.
     *
     * Le texte s'écrit en Markdown. Le ciblage combine des profils (`target_profiles`) et des
     * comptes choisis (`target_user_ids`) ; personne n'est prévenu tant que le brouillon n'est
     * pas envoyé.
     */
    #[Created]
    public function store(Request $request, SaveAnnouncementData $data, SaveAnnouncementDraft $save): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => ($this->show)($save(null, $data, $request->user())->id)->created());
    }

    /**
     * Modifier un brouillon.
     *
     * Seul un brouillon se modifie : `409 ANNOUNCEMENT_NOT_DRAFT` pour un communiqué envoyé ou
     * retiré.
     */
    public function update(Request $request, string $announcement, SaveAnnouncementData $data, SaveAnnouncementDraft $save): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => ($this->show)($save(Announcement::findOrFail($announcement), $data, $request->user())->id));
    }

    /**
     * Dupliquer un communiqué.
     *
     * Rend un brouillon neuf depuis un communiqué envoyé ou retiré : même titre, même texte,
     * même ciblage, pièces jointes copiées. `skipped_attachments` compte les pièces dont le
     * fichier a disparu et qui ne sont pas reprises. `409 ANNOUNCEMENT_IS_DRAFT` : un brouillon
     * se modifie, il ne se duplique pas.
     */
    #[Created]
    public function duplicate(Request $request, string $announcement, DuplicateAnnouncement $duplicate): AnnouncementDuplicateData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $announcement, $duplicate) {
            $original = Announcement::with('attachments')->findOrFail($announcement);
            [$draft, $skipped] = $duplicate($original, $request->user());
            $this->journal->announcementDuplicated($draft, $original);

            return (new AnnouncementDuplicateData(($this->show)($draft->id), $skipped))->created();
        });
    }

    /**
     * Supprimer un brouillon.
     *
     * Avec ses pièces jointes. Seul un brouillon se supprime : `409 ANNOUNCEMENT_NOT_DRAFT`.
     */
    #[NoContent]
    public function destroy(Request $request, string $announcement, DeleteAnnouncementDraft $delete): Response
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $delete) {
            $this->journal->announcementDeleted($delete(Announcement::findOrFail($announcement)));

            return response()->noContent();
        });
    }

    /**
     * Joindre un fichier à un brouillon.
     *
     * Le corps part en `multipart/form-data`, champ `file` : un PDF ou une image JPEG, PNG ou
     * WebP, 10 Mo au plus, cinq pièces au plus par communiqué. Le type est lu dans le contenu
     * du fichier, pas dans son nom. Rend le communiqué. `409 ANNOUNCEMENT_NOT_DRAFT` pour un
     * communiqué envoyé ou retiré.
     */
    #[Created]
    #[BodyFromRules(rulesMethod: 'attachmentRules', mediaType: 'multipart/form-data')]
    public function addAttachment(Request $request, string $announcement, AddAnnouncementAttachment $add): AdminAnnouncementData
    {
        $request->validate(self::attachmentRules(), self::attachmentMessages());

        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $announcement, $add) {
            $add(Announcement::findOrFail($announcement), $request->file('file'));

            return ($this->show)($announcement)->created();
        });
    }

    /**
     * Retirer une pièce jointe d'un brouillon.
     *
     * Rend le communiqué. `409 ANNOUNCEMENT_NOT_DRAFT` pour un communiqué envoyé ou retiré.
     */
    public function removeAttachment(Request $request, string $announcement, string $attachment, RemoveAnnouncementAttachment $remove): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $attachment, $remove) {
            $remove(Announcement::findOrFail($announcement), AnnouncementAttachment::findOrFail($attachment));

            return ($this->show)($announcement);
        });
    }

    /**
     * Télécharger une pièce jointe.
     *
     * Toujours servie en téléchargement (`Content-Disposition: attachment`), au type enregistré,
     * avec `X-Content-Type-Options: nosniff`.
     */
    #[FileResponse]
    public function downloadAttachment(string $announcement, string $attachment, StreamAnnouncementAttachment $stream): StreamedResponse
    {
        return $stream(AnnouncementAttachment::where('announcement_id', $announcement)->findOrFail($attachment));
    }

    /**
     * Compter les destinataires d'un ciblage.
     *
     * Le décompte qui partira à l'envoi : les comptes actifs des profils cochés et les comptes
     * choisis, sans l'expéditeur ; `with_email` compte ceux qui ont une adresse.
     */
    public function preview(Request $request, PreviewRecipientsData $data, PreviewAnnouncementRecipients $preview): RecipientPreviewData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => $preview($data->targetProfiles, $data->targetUserIds, $request->user()));
    }

    /**
     * Chercher des comptes à cibler.
     *
     * Les comptes actifs dont le nom, l'e-mail ou le téléphone contient `q` (deux caractères
     * au moins, sinon une liste vide), vingt au plus, par nom. Avec `announcement_id`, ses
     * destinataires sont signalés par `is_recipient`.
     *
     * @return list<AnnouncementUserData>
     */
    #[QueryParameter('q', 'Le texte cherché, deux caractères au moins.', type: 'string')]
    #[QueryParameter('announcement_id', 'Un communiqué envoyé dont signaler les destinataires.', type: 'string')]
    public function searchUsers(Request $request, SearchAnnouncementUsers $search): array
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => $search((string) $request->query('q', ''), $request->query('announcement_id')));
    }

    /**
     * Le suivi des destinataires d'un communiqué.
     *
     * Les non-lus d'abord, puis par nom ; pour chacun, la lecture, l'e-mail, les relances, et
     * `added_at` pour une personne ajoutée après l'envoi.
     */
    #[QueryParameter('filter[read]', 'Un de `read`, `unread`.', type: 'string')]
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Destinataires par page, au plus 100.', type: 'int', default: 25)]
    public function recipients(Request $request, string $announcement, ListAnnouncementRecipients $list): AnnouncementRecipientPageData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list($announcement, $request->query()));
    }

    /**
     * Envoyer un brouillon.
     *
     * Arrête la liste des destinataires du ciblage à cet instant, puis les prévient en tâche de
     * fond : une notification, et un e-mail à ceux qui ont une adresse et ne l'ont pas refusé.
     * `409 ANNOUNCEMENT_NOT_DRAFT` pour un communiqué déjà envoyé ; `422` sans titre ni texte,
     * ou quand le ciblage ne vise personne.
     */
    public function send(Request $request, string $announcement, SendAnnouncement $send): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $announcement, $send) {
            $sent = $send(Announcement::findOrFail($announcement), $request->user());
            $detail = ($this->show)($sent->id);
            $this->journal->announcementSent($sent, $detail->recipientsCount);

            return $detail;
        });
    }

    /**
     * Relancer un communiqué.
     *
     * Sans `recipient_ids`, les non-lus dont le compte est actif — tous ceux de l'envoi
     * d'origine, et, pour une personne ajoutée après l'envoi, à condition de l'avoir reçu depuis
     * plus d'une heure ; avec, les lignes choisies, lecteurs compris. Le mot facultatif (`note`, 200
     * caractères) devient le texte de la notification et ouvre l'e-mail ; la notification
     * s'intitule « Rappel : {titre} ». Une relance ne change pas la lecture. Refus :
     * `409 ANNOUNCEMENT_NOT_SENT` (seul un communiqué envoyé se relance),
     * `409 ANNOUNCEMENT_REMINDED_RECENTLY` (une heure au moins entre deux relances),
     * `409 ANNOUNCEMENT_ALL_READ` (tout le monde a lu), `409 ANNOUNCEMENT_NOTHING_TO_REMIND`
     * (plus personne à relancer) ; `422` sur `recipient_ids` pour une ligne d'un autre
     * communiqué.
     */
    public function remind(Request $request, string $announcement, RemindAnnouncementData $data, RemindAnnouncement $remind): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $data, $remind) {
            $model = Announcement::findOrFail($announcement);
            $count = $remind($model, $data->recipientIds, $data->note);
            $model->refresh();
            $this->journal->announcementReminded($model, $count, $data->recipientIds !== null, $model->last_reminder_note);

            return ($this->show)($announcement);
        });
    }

    /**
     * Les nouveaux du ciblage d'un communiqué envoyé.
     *
     * Ce que le ciblage d'origine donnerait aujourd'hui, moins ceux qui l'ont déjà reçu et
     * l'expéditeur ; `with_email` compte ceux qui ont une adresse.
     */
    public function newRecipients(Request $request, string $announcement, PreviewNewAnnouncementRecipients $preview): RecipientPreviewData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => RecipientPreviewData::fromUsers($preview(Announcement::findOrFail($announcement))));
    }

    /**
     * Ajouter des destinataires à un communiqué envoyé.
     *
     * Les comptes choisis (`user_ids`), ou les nouveaux du ciblage (`new_from_targeting`). Ils
     * reçoivent l'envoi d'origine, notification et e-mail. `409 ANNOUNCEMENT_NOT_SENT` pour un
     * brouillon ou un communiqué retiré ; `422` sur `user_ids` quand personne n'est à ajouter.
     */
    public function addRecipients(Request $request, string $announcement, AddAnnouncementRecipientsData $data, AddAnnouncementRecipients $add): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $data, $add) {
            $model = Announcement::findOrFail($announcement);
            $this->journal->announcementRecipientsAdded($model, $add($model, $data->userIds, $data->newFromTargeting));

            return ($this->show)($announcement);
        });
    }

    /**
     * Retirer un communiqué.
     *
     * Les destinataires ne le voient plus : l'ouvrir leur répond `410 ANNOUNCEMENT_WITHDRAWN`.
     * `409 ANNOUNCEMENT_NOT_SENT` pour un communiqué qui n'est pas envoyé.
     */
    public function withdraw(Request $request, string $announcement, WithdrawAnnouncement $withdraw): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $announcement, $withdraw) {
            $this->journal->announcementWithdrawn($withdraw(Announcement::findOrFail($announcement), $request->user()));

            return ($this->show)($announcement);
        });
    }

    /** @return array<string, list<string>> */
    public static function attachmentRules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.AddAnnouncementAttachment::MAX_KILOBYTES, 'mimetypes:'.implode(',', AddAnnouncementAttachment::MIME_TYPES)],
        ];
    }

    /** @return array<string, string> */
    public static function attachmentMessages(): array
    {
        return [
            // Un fichier trop gros pour PHP arrive VIDE : c'est ce message-là qui s'affiche.
            'file.required' => 'Aucun fichier reçu : choisissez un fichier de 10 Mo au plus.',
            // Un fichier que PHP n'a pas pu recevoir (trop gros pour le serveur, coupure).
            'file.uploaded' => 'Le fichier n\'a pas pu être reçu : 10 Mo au plus.',
            'file.max' => 'Un fichier fait 10 Mo au plus.',
            'file.mimetypes' => 'Seuls les PDF et les images JPEG, PNG ou WebP sont acceptés.',
        ];
    }
}
