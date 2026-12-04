<?php

namespace App\Domains\Identity\Presentation\Api\V1;

use App\Domains\Identity\Application\Actions\ListDeviceSessions;
use App\Domains\Identity\Application\Actions\RevokeDeviceSession;
use App\Domains\Identity\Application\Actions\RevokeOtherDeviceSessions;
use App\Domains\Identity\Application\Data\DeviceSessionData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Spatie\LaravelData\DataCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les appareils connectés au compte : les lister, en couper un, couper tous les autres.
 *
 * Comme `/auth/me`, ces routes servent les quatre espaces et ne portent aucune
 * `permission:` : la portée vient de l'utilisateur authentifié.
 */
#[Group('Identity — Compte')]
final class DeviceSessionController
{
    use GuardsInternalFailures;

    /**
     * Mes appareils connectés.
     *
     * Les sessions encore valides, la plus récemment active d'abord ; `is_current` marque
     * celle de la requête.
     *
     * @return DataCollection<int, DeviceSessionData>
     */
    public function index(Request $request, ListDeviceSessions $list): DataCollection
    {
        return $this->guard($request, 'la lecture des appareils connectés', 'La liste des appareils n\'a pas pu être chargée. Réessayez.', 'SESSIONS_READ_FAILED',
            fn () => DeviceSessionData::collect($list($this->user($request)), DataCollection::class));
    }

    /**
     * Déconnecter un de mes appareils.
     *
     * `404 NOT_FOUND` si la session n'est pas la vôtre ou n'existe plus.
     */
    public function destroy(Request $request, int $id, RevokeDeviceSession $revoke, IdentityJournal $journal): Response
    {
        return $this->guard($request, 'la déconnexion d\'un appareil', 'Cet appareil n\'a pas pu être déconnecté. Réessayez.', 'SESSION_REVOKE_FAILED', function () use ($request, $id, $revoke, $journal) {
            $userAgent = $revoke($this->user($request), $id);
            $journal->sessionRevoked($this->user($request), $userAgent);

            return response()->noContent();
        });
    }

    /** Déconnecter tous mes autres appareils. */
    public function logoutOthers(Request $request, RevokeOtherDeviceSessions $revoke, IdentityJournal $journal): Response
    {
        return $this->guard($request, 'la déconnexion des autres appareils', 'Les autres appareils n\'ont pas pu être déconnectés. Réessayez.', 'SESSIONS_REVOKE_FAILED', function () use ($request, $revoke, $journal) {
            $revoke($this->user($request));
            $journal->otherSessionsRevoked($this->user($request));

            return response()->noContent();
        });
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
