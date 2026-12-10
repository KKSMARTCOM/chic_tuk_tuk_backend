<?php

namespace App\Domains\Announcement\Application\Actions;

use App\Domains\Announcement\Application\Data\AnnouncementAttachmentData;
use App\Domains\Announcement\Application\Data\MyAnnouncementData;
use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use App\Domains\Announcement\Domain\Rules\AnnouncementBody;
use App\Domains\Identity\Domain\Models\User;

/**
 * Un communiqué reçu, ouvert par son destinataire : la première ouverture le marque lu
 * (`ReadAnnouncement`, qui porte aussi la portée et le refus d'un communiqué retiré).
 */
final class ShowMyAnnouncement
{
    public function __construct(private readonly ReadAnnouncement $read) {}

    public function __invoke(User $user, string $id): MyAnnouncementData
    {
        $recipient = ($this->read)($user, $id);
        $a = $recipient->announcement;

        return new MyAnnouncementData(
            id: $a->id,
            title: $a->title,
            bodyHtml: AnnouncementBody::toHtml((string) $a->body),
            sentAt: $a->sent_at->toIso8601String(),
            readAt: $recipient->read_at?->toIso8601String(),
            attachments: $a->attachments->map(fn (AnnouncementAttachment $f) => AnnouncementAttachmentData::fromModel($f))->all(),
        );
    }
}
