<?php

namespace App\Domains\Identity\Presentation\Api\V1;

use App\Domains\Identity\Application\Actions\AuthenticateUser;
use App\Domains\Identity\Application\Actions\UpdateProfile;
use App\Domains\Identity\Application\Data\LoginData;
use App\Domains\Identity\Application\Data\LoginResponseData;
use App\Domains\Identity\Application\Data\UpdateProfileData;
use App\Domains\Identity\Application\Data\UserData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Shared\Http\ApiException;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use App\Shared\Http\InternalFailure;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * La connexion et le compte courant. Chaque méthode passe par la garde partagée
 * (`GuardsInternalFailures`), sauf `login`, dont le `catch` trace aussi les refus.
 */
#[Group('Identity — Compte')]
final class AuthController
{
    use GuardsInternalFailures;

    /**
     * Se connecter.
     *
     * Renvoie un jeton Bearer, montré une seule fois, et le compte connecté.
     *
     * Refus : `422 VALIDATION_FAILED` (identifiants incorrects), `423 ACCOUNT_LOCKED` (trop
     * d'essais ; `retry_after` en secondes), `403 ACCOUNT_DISABLED` (compte désactivé),
     * `409 PROFIL_AMBIGUOUS` (la même adresse ouvre plusieurs espaces : renvoyer la requête
     * avec `profil`, choisi parmi `profils`), `500 LOGIN_FAILED`.
     */
    public function login(LoginData $data, Request $request, AuthenticateUser $authenticate, IdentityJournal $journal): LoginResponseData
    {
        try {
            $issued = $authenticate($data, (string) $request->ip(), $request->userAgent());
            $journal->loggedIn($issued->user);

            return new LoginResponseData($issued->plainTextToken, UserData::fromModel($issued->user));
        } catch (ValidationException $e) {
            $journal->loginFailed($data->email, 'bad_credentials');

            throw $e;
        } catch (ApiException $e) {
            // Un 409 PROFIL_AMBIGUOUS n'est pas un refus : le mot de passe était bon, il
            // manque le profil, et la connexion suivante sera tracée.
            $reason = match ($e->errorCode) {
                'ACCOUNT_LOCKED' => 'locked',
                'ACCOUNT_DISABLED' => 'disabled',
                default => null,
            };
            if ($reason) {
                $journal->loginFailed($data->email, $reason);
            }

            throw $e;
        } catch (\Throwable $e) {
            Log::error('Erreur lors de la connexion : '.$e->getMessage(), [
                'exception' => $e,
                'email' => $data->email,
                'ip' => $request->ip(),
            ]);

            throw new InternalFailure('LOGIN_FAILED', 'La connexion a échoué pour une raison technique. Réessayez dans un instant.', $e);
        }
    }

    /**
     * Se déconnecter.
     *
     * Coupe le seul jeton courant : les autres appareils restent connectés.
     */
    #[NoContent]
    public function logout(Request $request, IdentityJournal $journal): Response
    {
        return $this->guard($request, 'la déconnexion', 'La déconnexion a échoué pour une raison technique. Réessayez.', 'LOGOUT_FAILED', function () use ($request, $journal) {
            $request->user()->currentAccessToken()->delete();
            $journal->loggedOut($request->user());

            return response()->noContent();
        });
    }

    /**
     * Le compte connecté.
     *
     * Ses permissions sont les permissions EFFECTIVES (rôles et attributions directes) : de
     * quoi construire la navigation.
     */
    public function me(Request $request): UserData
    {
        return $this->guard($request, 'la lecture du profil courant', 'Votre profil n\'a pas pu être chargé. Réessayez.', 'PROFILE_READ_FAILED',
            fn () => UserData::fromModel($request->user()));
    }

    /**
     * Modifier son profil : nom, téléphone, adresse.
     *
     * Ouvert aux quatre espaces : c'est l'utilisateur qu'on modifie. Ni l'e-mail ni la photo.
     */
    public function updateProfile(UpdateProfileData $data, Request $request, UpdateProfile $update): UserData
    {
        return $this->guard($request, 'la mise à jour du profil', 'Votre profil n\'a pas pu être mis à jour. Réessayez.', 'PROFILE_UPDATE_FAILED',
            fn () => UserData::fromModel($update($request->user(), $data)));
    }
}
