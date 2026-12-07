<?php

namespace App\Domains\Notification\Presentation\Api\V1;

use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Application\Actions\DeleteNotifications;
use App\Domains\Notification\Application\Actions\ForgetDevice;
use App\Domains\Notification\Application\Actions\ListNotifications;
use App\Domains\Notification\Application\Actions\MarkNotificationRead;
use App\Domains\Notification\Application\Actions\RegisterDevice;
use App\Domains\Notification\Application\Actions\UpdateNotificationPreferences;
use App\Domains\Notification\Application\Data\DeletedNotificationsData;
use App\Domains\Notification\Application\Data\DeviceTokenData;
use App\Domains\Notification\Application\Data\NotificationPageData;
use App\Domains\Notification\Application\Data\NotificationPreferencesData;
use App\Domains\Notification\Application\Data\UpdatePreferencesData;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Notifications : appareils, cloche, préférences.
 *
 * ⚠️ Ces routes servent les QUATRE espaces — agent, client, admin, propriétaire — parce
 * que c'est toute l'application qui est installée et notifiée. Elles ne portent donc ni
 * `abilities:` ni `permission:` : la portée vient de `Auth::user()`, comme pour le profil.
 */
#[Group('Notification — Compte')]
final class NotificationController
{
    use GuardsInternalFailures;

    public function index(Request $request, ListNotifications $list): NotificationPageData
    {
        return $this->guard($request, 'la lecture des notifications', 'Vos notifications n\'ont pas pu être chargées. Réessayez.', 'NOTIFICATIONS_READ_FAILED', function () use ($request, $list) {
            [$page, $unread] = $list(
                $this->user($request),
                max(1, (int) $request->query('page', 1)),
                // `filter=unread` seul filtre ; toute autre valeur, tableau compris, vaut « toutes ».
                $request->query('filter') === 'unread',
            );

            return NotificationPageData::fromPaginator($page, $unread);
        });
    }

    #[NoContent]
    public function markRead(Request $request, int $id, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le marquage d\'une notification', 'Cette notification n\'a pas pu être marquée comme lue.', 'NOTIFICATION_READ_FAILED', function () use ($request, $id, $mark) {
            $mark($this->user($request), $id);

            return response()->noContent();
        });
    }

    #[NoContent]
    public function markUnread(Request $request, int $id, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le retour d\'une notification à « non lue »', 'Cette notification n\'a pas pu être marquée comme non lue.', 'NOTIFICATION_UNREAD_FAILED', function () use ($request, $id, $mark) {
            $mark->unread($this->user($request), $id);

            return response()->noContent();
        });
    }

    #[NoContent]
    public function destroy(Request $request, int $id, DeleteNotifications $delete): Response
    {
        return $this->guard($request, 'la suppression d\'une notification', 'Cette notification n\'a pas pu être supprimée.', 'NOTIFICATION_DELETE_FAILED', function () use ($request, $id, $delete) {
            $delete->one($this->user($request), $id);

            return response()->noContent();
        });
    }

    public function destroyRead(Request $request, DeleteNotifications $delete): DeletedNotificationsData
    {
        return $this->guard($request, 'la suppression des notifications lues', 'Vos notifications lues n\'ont pas pu être supprimées.', 'NOTIFICATIONS_DELETE_READ_FAILED',
            fn () => new DeletedNotificationsData($delete->read($this->user($request))));
    }

    #[NoContent]
    public function markAllRead(Request $request, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le marquage de toutes les notifications', 'Vos notifications n\'ont pas pu être marquées comme lues.', 'NOTIFICATIONS_READ_ALL_FAILED', function () use ($request, $mark) {
            $mark->tout($this->user($request));

            return response()->noContent();
        });
    }

    #[NoContent]
    public function registerDevice(Request $request, DeviceTokenData $data, RegisterDevice $register): Response
    {
        return $this->guard($request, 'l\'enregistrement d\'un appareil', 'Cet appareil n\'a pas pu être enregistré.', 'DEVICE_REGISTER_FAILED', function () use ($request, $data, $register) {
            $user = $this->user($request);
            $session = $user->currentAccessToken();

            $register(
                $user,
                $data->token,
                $session instanceof PersonalAccessToken ? (int) $session->getKey() : null,
            );

            return response()->noContent();
        });
    }

    #[NoContent]
    public function forgetDevice(Request $request, DeviceTokenData $data, ForgetDevice $forget): Response
    {
        return $this->guard($request, 'le retrait d\'un appareil', 'Cet appareil n\'a pas pu être retiré.', 'DEVICE_FORGET_FAILED', function () use ($request, $data, $forget) {
            $forget($this->user($request), $data->token);

            return response()->noContent();
        });
    }

    public function preferences(Request $request): NotificationPreferencesData
    {
        return $this->guard($request, 'la lecture des préférences', 'Vos préférences n\'ont pas pu être chargées.', 'PREFERENCES_READ_FAILED',
            fn () => NotificationPreferencesData::fromUser($this->user($request)));
    }

    public function updatePreferences(Request $request, UpdatePreferencesData $data, UpdateNotificationPreferences $update): NotificationPreferencesData
    {
        return $this->guard($request, 'la modification des préférences', 'Vos préférences n\'ont pas pu être enregistrées.', 'PREFERENCES_UPDATE_FAILED',
            fn () => NotificationPreferencesData::fromUser($update($this->user($request), $data)));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
