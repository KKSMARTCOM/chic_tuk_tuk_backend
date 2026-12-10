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

    public function index(Request $request, ListAnnouncements $list): AdminAnnouncementPageData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list($request->query()));
    }

    public function show(Request $request, string $announcement): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => ($this->show)($announcement));
    }

    #[Created]
    public function store(Request $request, SaveAnnouncementData $data, SaveAnnouncementDraft $save): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => ($this->show)($save(null, $data, $request->user())->id)->created());
    }

    public function update(Request $request, string $announcement, SaveAnnouncementData $data, SaveAnnouncementDraft $save): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => ($this->show)($save(Announcement::findOrFail($announcement), $data, $request->user())->id));
    }

    /** Un brouillon neuf depuis un communiqué envoyé ou retiré (2026-11-04). */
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

    #[NoContent]
    public function destroy(Request $request, string $announcement, DeleteAnnouncementDraft $delete): Response
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $delete) {
            $this->journal->announcementDeleted($delete(Announcement::findOrFail($announcement)));

            return response()->noContent();
        });
    }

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

    public function removeAttachment(Request $request, string $announcement, string $attachment, RemoveAnnouncementAttachment $remove): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $attachment, $remove) {
            $remove(Announcement::findOrFail($announcement), AnnouncementAttachment::findOrFail($attachment));

            return ($this->show)($announcement);
        });
    }

    #[FileResponse]
    public function downloadAttachment(string $announcement, string $attachment, StreamAnnouncementAttachment $stream): StreamedResponse
    {
        return $stream(AnnouncementAttachment::where('announcement_id', $announcement)->findOrFail($attachment));
    }

    public function preview(Request $request, PreviewRecipientsData $data, PreviewAnnouncementRecipients $preview): RecipientPreviewData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => $preview($data->targetProfiles, $data->targetUserIds, $request->user()));
    }

    /** @return list<AnnouncementUserData> */
    public function searchUsers(Request $request, SearchAnnouncementUsers $search): array
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => $search((string) $request->query('q', ''), $request->query('announcement_id')));
    }

    public function recipients(Request $request, string $announcement, ListAnnouncementRecipients $list): AnnouncementRecipientPageData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list($announcement, $request->query()));
    }

    public function send(Request $request, string $announcement, SendAnnouncement $send): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($request, $announcement, $send) {
            $sent = $send(Announcement::findOrFail($announcement), $request->user());
            $detail = ($this->show)($sent->id);
            $this->journal->announcementSent($sent, $detail->recipientsCount);

            return $detail;
        });
    }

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

    /** « Les nouveaux du ciblage » d'un communiqué envoyé (2026-11-04). */
    public function newRecipients(Request $request, string $announcement, PreviewNewAnnouncementRecipients $preview): RecipientPreviewData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE,
            fn () => RecipientPreviewData::fromUsers($preview(Announcement::findOrFail($announcement))));
    }

    public function addRecipients(Request $request, string $announcement, AddAnnouncementRecipientsData $data, AddAnnouncementRecipients $add): AdminAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, function () use ($announcement, $data, $add) {
            $model = Announcement::findOrFail($announcement);
            $this->journal->announcementRecipientsAdded($model, $add($model, $data->userIds, $data->newFromTargeting));

            return ($this->show)($announcement);
        });
    }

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
