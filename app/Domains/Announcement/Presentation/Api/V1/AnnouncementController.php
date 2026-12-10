<?php

namespace App\Domains\Announcement\Presentation\Api\V1;

use App\Domains\Announcement\Application\Actions\CountUnreadAnnouncements;
use App\Domains\Announcement\Application\Actions\ListMyAnnouncements;
use App\Domains\Announcement\Application\Actions\ReadAnnouncement;
use App\Domains\Announcement\Application\Actions\ShowMyAnnouncement;
use App\Domains\Announcement\Application\Actions\StreamAnnouncementAttachment;
use App\Domains\Announcement\Application\Data\MyAnnouncementData;
use App\Domains\Announcement\Application\Data\MyAnnouncementPageData;
use App\Domains\Announcement\Application\Data\UnreadAnnouncementsData;
use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Http\ApiDocs\FileResponse;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Les communiqués reçus (2026-10-13).
 *
 * ⚠️ Comme `/notifications` : ni `abilities:` ni `permission:`, les quatre espaces s'en
 * servent. La portée vient de la ligne destinataire de `Auth::user()`.
 */
#[Group('Announcement — Destinataire')]
final class AnnouncementController
{
    use GuardsInternalFailures;

    private const WHAT = 'la lecture d\'un communiqué reçu';

    private const MESSAGE = 'Vos communiqués n\'ont pas pu être chargés. Réessayez.';

    private const CODE = 'ANNOUNCEMENTS_READ_FAILED';

    /**
     * Mes communiqués.
     *
     * Les communiqués envoyés que j'ai reçus, du plus récent au plus ancien, avec leur état de
     * lecture. Un communiqué retiré n'y figure plus.
     */
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('per_page', 'Communiqués par page, au plus 100.', type: 'int', default: 25)]
    public function index(Request $request, ListMyAnnouncements $list): MyAnnouncementPageData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $list($this->user($request), $request->query()));
    }

    /**
     * Le nombre de mes communiqués non lus.
     *
     * `only_id` donne le communiqué quand il n'y en a qu'un, pour l'ouvrir directement.
     */
    public function unreadCount(Request $request, CountUnreadAnnouncements $count): UnreadAnnouncementsData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $count($this->user($request)));
    }

    /**
     * Ouvrir un communiqué reçu.
     *
     * La première ouverture le marque lu, et marque lue sa notification. `404` pour un
     * communiqué qu'on n'a pas reçu ; `410 ANNOUNCEMENT_WITHDRAWN` pour un communiqué retiré.
     */
    public function show(Request $request, string $announcement, ShowMyAnnouncement $show): MyAnnouncementData
    {
        return $this->guard($request, self::WHAT, self::MESSAGE, self::CODE, fn () => $show($this->user($request), $announcement));
    }

    /**
     * Télécharger une pièce jointe d'un communiqué reçu.
     *
     * Même portée que l'ouverture, qu'elle vaut : `404` pour un communiqué qu'on n'a pas reçu,
     * `410 ANNOUNCEMENT_WITHDRAWN` pour un communiqué retiré. Toujours servie en
     * téléchargement, avec `X-Content-Type-Options: nosniff`.
     */
    #[FileResponse]
    public function downloadAttachment(Request $request, string $announcement, string $attachment, ReadAnnouncement $read, StreamAnnouncementAttachment $stream): StreamedResponse
    {
        // Même portée que l'ouverture : un téléchargement vaut lecture.
        $recipient = $read($this->user($request), $announcement);
        $file = $recipient->announcement->attachments->firstWhere('id', $attachment)
            ?? throw (new ModelNotFoundException)->setModel(AnnouncementAttachment::class);

        return $stream($file);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
