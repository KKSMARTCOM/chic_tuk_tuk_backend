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
use App\Shared\Http\ApiDocs\BodyFromRules;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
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

    /**
     * La page de notifications du compte, et le nombre de non lues.
     *
     * Tout compte connecté, quel que soit son profil : pas de permission. 15 notifications par
     * page, les plus récentes d'abord. `unread_count` compte toutes les non lues du compte, pas
     * seulement celles de la page. Une notification « Nouvelle réservation disponible » disparaît
     * de la liste et du compte dès que la course est prise, et revient si elle se libère.
     */
    #[QueryParameter('page', 'Numéro de page.', type: 'int', default: 1)]
    #[QueryParameter('filter', '`unread` : les non lues seulement. Toute autre valeur, ou son absence : toutes.', type: 'string')]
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

    /**
     * Marquer une notification comme lue.
     *
     * `404 NOT_FOUND` : notification inconnue, ou celle d'un autre compte. L'identifiant est un
     * entier.
     */
    #[NoContent]
    public function markRead(Request $request, int $id, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le marquage d\'une notification', 'Cette notification n\'a pas pu être marquée comme lue.', 'NOTIFICATION_READ_FAILED', function () use ($request, $id, $mark) {
            $mark($this->user($request), $id);

            return response()->noContent();
        });
    }

    /**
     * Remettre une notification à « non lue ».
     *
     * `404 NOT_FOUND` : notification inconnue, ou celle d'un autre compte. L'identifiant est un
     * entier.
     */
    #[NoContent]
    public function markUnread(Request $request, int $id, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le retour d\'une notification à « non lue »', 'Cette notification n\'a pas pu être marquée comme non lue.', 'NOTIFICATION_UNREAD_FAILED', function () use ($request, $id, $mark) {
            $mark->unread($this->user($request), $id);

            return response()->noContent();
        });
    }

    /**
     * Supprimer une notification.
     *
     * `404 NOT_FOUND` : notification inconnue, ou celle d'un autre compte. L'identifiant est un
     * entier.
     */
    #[NoContent]
    public function destroy(Request $request, int $id, DeleteNotifications $delete): Response
    {
        return $this->guard($request, 'la suppression d\'une notification', 'Cette notification n\'a pas pu être supprimée.', 'NOTIFICATION_DELETE_FAILED', function () use ($request, $id, $delete) {
            $delete->one($this->user($request), $id);

            return response()->noContent();
        });
    }

    /**
     * Supprimer toutes ses notifications lues.
     *
     * Les non lues restent. `deleted` compte les notifications lues qui étaient affichées dans la
     * liste.
     */
    public function destroyRead(Request $request, DeleteNotifications $delete): DeletedNotificationsData
    {
        return $this->guard($request, 'la suppression des notifications lues', 'Vos notifications lues n\'ont pas pu être supprimées.', 'NOTIFICATIONS_DELETE_READ_FAILED',
            fn () => new DeletedNotificationsData($delete->read($this->user($request))));
    }

    /**
     * Marquer toutes ses notifications comme lues.
     */
    #[NoContent]
    public function markAllRead(Request $request, MarkNotificationRead $mark): Response
    {
        return $this->guard($request, 'le marquage de toutes les notifications', 'Vos notifications n\'ont pas pu être marquées comme lues.', 'NOTIFICATIONS_READ_ALL_FAILED', function () use ($request, $mark) {
            $mark->tout($this->user($request));

            return response()->noContent();
        });
    }

    /**
     * Enregistrer l'appareil courant pour les notifications push.
     *
     * Le jeton de l'appareil voyage dans le corps, jamais dans l'URL ; 255 caractères au plus. Un
     * jeton déjà connu passe au compte connecté : l'ancien compte du téléphone n'est plus notifié.
     * L'appareil est rattaché à la session en cours et cesse d'être notifié quand cette session
     * est révoquée (déconnexion, liste des appareils, changement de mot de passe).
     */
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

    /**
     * Oublier un appareil, à la déconnexion.
     *
     * Le jeton de l'appareil voyage dans le corps, jamais dans l'URL. Répond 204 même si le jeton
     * est inconnu ou appartient à un autre compte, sans rien toucher dans ce cas.
     */
    #[NoContent]
    #[BodyFromRules(data: DeviceTokenData::class)]
    public function forgetDevice(Request $request, DeviceTokenData $data, ForgetDevice $forget): Response
    {
        return $this->guard($request, 'le retrait d\'un appareil', 'Cet appareil n\'a pas pu être retiré.', 'DEVICE_FORGET_FAILED', function () use ($request, $data, $forget) {
            $forget($this->user($request), $data->token);

            return response()->noContent();
        });
    }

    /**
     * Les préférences de notification du compte.
     *
     * Un réglage jamais choisi vaut « activé ». `push_notifications` gouverne les notifications
     * sur les appareils ; la notification reste visible dans la liste dans tous les cas.
     * `email_notifications` ne gouverne que l'e-mail des communiqués.
     */
    public function preferences(Request $request): NotificationPreferencesData
    {
        return $this->guard($request, 'la lecture des préférences', 'Vos préférences n\'ont pas pu être chargées.', 'PREFERENCES_READ_FAILED',
            fn () => NotificationPreferencesData::fromUser($this->user($request)));
    }

    /**
     * Modifier ses préférences de notification.
     *
     * Ne change que les champs envoyés : l'autre réglage reste tel quel.
     */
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
