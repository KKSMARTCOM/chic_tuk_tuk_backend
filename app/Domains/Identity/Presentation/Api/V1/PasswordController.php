<?php

namespace App\Domains\Identity\Presentation\Api\V1;

use App\Domains\Identity\Application\Actions\ChangePassword;
use App\Domains\Identity\Application\Actions\ResetPassword;
use App\Domains\Identity\Application\Actions\SendPasswordResetLinks;
use App\Domains\Identity\Application\Data\ChangePasswordData;
use App\Domains\Identity\Application\Data\ForgotPasswordData;
use App\Domains\Identity\Application\Data\ResetPasswordData;
use App\Domains\Identity\Application\Journal\IdentityJournal;
use App\Shared\Data\MessageData;
use App\Shared\Http\ApiDocs\NoContent;
use App\Shared\Http\GuardsInternalFailures;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Les mots de passe. Garde partagée partout, sauf `forgot`, muette par conception.
 */
#[Group('Identity — Compte')]
final class PasswordController
{
    use GuardsInternalFailures;

    /**
     * Changer son mot de passe.
     *
     * Exige le mot de passe actuel. `500 PASSWORD_CHANGE_FAILED` en cas de panne.
     */
    #[NoContent]
    public function change(ChangePasswordData $data, Request $request, ChangePassword $change, IdentityJournal $journal): Response
    {
        return $this->guard($request, 'le changement de mot de passe', 'Le changement de mot de passe a échoué pour une raison technique. Réessayez.', 'PASSWORD_CHANGE_FAILED', function () use ($data, $request, $change, $journal) {
            $change($request->user(), $data);
            $journal->passwordChanged($request->user());

            return response()->noContent();
        });
    }

    /**
     * Demander un lien de réinitialisation.
     *
     * Réponse toujours identique, que l'adresse existe ou non : elle ne dit jamais si un
     * compte existe.
     *
     * ⚠️ Seule méthode de l'API dont le catch **ne renvoie pas d'erreur** : un échec ne peut
     * survenir que pour une adresse EXISTANTE (les adresses inconnues sortent de l'action sans
     * rien tenter). Un 500 spécifique dirait « ce compte existe » et rouvrirait l'énumération
     * des comptes. L'incident part au journal, l'appelant reçoit le message nominal.
     */
    public function forgot(ForgotPasswordData $data, SendPasswordResetLinks $send): MessageData
    {
        try {
            $send($data);
        } catch (\Throwable $e) {
            Log::error('Erreur lors de la demande de réinitialisation : '.$e->getMessage(), [
                'exception' => $e,
                'email' => $data->email,
            ]);
        }

        return new MessageData("Si un compte existe pour cette adresse, un email vient d'être envoyé.");
    }

    /**
     * Réinitialiser son mot de passe avec le lien reçu.
     *
     * `500 PASSWORD_RESET_FAILED` en cas de panne : redemander un lien.
     */
    #[NoContent]
    public function reset(ResetPasswordData $data, Request $request, ResetPassword $reset, IdentityJournal $journal): Response
    {
        return $this->guard($request, 'la réinitialisation du mot de passe', 'La réinitialisation a échoué pour une raison technique. Redemandez un lien.', 'PASSWORD_RESET_FAILED', function () use ($data, $reset, $journal) {
            $journal->passwordReset($reset($data));

            return response()->noContent();
        // Jamais le jeton entier au journal : il vaut un accès au compte.
        }, ['token_prefix' => strtok($data->token, '.')]);
    }
}
