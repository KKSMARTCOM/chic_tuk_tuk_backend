<?php

namespace App\Domains\Identity\Application\Journal;

use App\Domains\Audit\Application\ActivityJournal;
use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\Role;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Les traces d'Identity (2026-12) : connexions, appareils, mots de passe, comptes et rôles.
 * Sorties mot pour mot de `ActivityJournal`, qui garde la plomberie (`record()`).
 *
 * ⚠️ Mêmes règles : tracer depuis le CONTRÔLEUR, APRÈS l'action réussie. Les `account*`
 * servent aussi Fleet (comptes propriétaires) et Workforce (comptes agents).
 */
final class IdentityJournal
{
    public function __construct(private readonly ActivityJournal $journal) {}

    // ----- Connexions et comptes ---------------------------------------------------------

    public function loggedIn(User $user): void
    {
        $this->journal->record(ActivityEvent::Login, $user, 'a ouvert une session', causer: $user);
    }

    /**
     * Une connexion refusée. `$user` est le compte visé quand il est connu — il ne l'est
     * pas pour une adresse inconnue, et l'adresse saisie est alors la seule trace.
     *
     * @param  'bad_credentials'|'locked'|'disabled'  $reason
     */
    public function loginFailed(string $email, string $reason, ?User $user = null): void
    {
        $why = match ($reason) {
            'locked' => 'compte verrouillé',
            'disabled' => 'compte désactivé',
            default => 'identifiants incorrects',
        };

        $this->journal->record(
            ActivityEvent::LoginFailed,
            $user,
            "Connexion refusée pour {$email} ({$why})",
            ['email' => $email, 'reason' => $reason],
            actor: '',
        );
    }

    public function loggedOut(User $user): void
    {
        $this->journal->record(ActivityEvent::Logout, $user, 'a fermé sa session', causer: $user);
    }

    public function sessionRevoked(User $user, ?string $userAgent): void
    {
        $this->journal->record(
            ActivityEvent::SessionRevoked,
            $user,
            'a déconnecté un de ses appareils',
            ['user_agent' => $userAgent],
            causer: $user,
        );
    }

    public function otherSessionsRevoked(User $user): void
    {
        $this->journal->record(ActivityEvent::OtherSessionsRevoked, $user, 'a déconnecté ses autres appareils', causer: $user);
    }

    public function passwordChanged(User $user): void
    {
        $this->journal->record(ActivityEvent::PasswordChanged, $user, 'a changé son mot de passe', causer: $user);
    }

    public function passwordReset(User $user): void
    {
        $this->journal->record(ActivityEvent::PasswordReset, $user, 'a réinitialisé son mot de passe par le lien reçu', causer: $user);
    }

    // ----- Comptes -----------------------------------------------------------------------
    //
    // Communs aux propriétaires, agents et administrateurs : « le compte propriétaire de
    // Rachid Bello ». Le libellé du profil vient de `Profil::label()`.

    /**
     * `$subject` : l'objet dont la fiche décrit ce compte, quand ce n'est pas le compte
     * lui-même — un AGENT, dont la fiche est adressée par l'agent et non par son compte.
     */
    public function accountCreated(User $account, ?Model $subject = null): void
    {
        $this->journal->record(ActivityEvent::AccountCreated, $subject ?? $account, "a créé le compte {$this->accountLabel($account)}", ['profil' => $account->profil]);
    }

    public function accountUpdated(User $account, ?Model $subject = null): void
    {
        $this->journal->record(ActivityEvent::AccountUpdated, $subject ?? $account, "a modifié le compte {$this->accountLabel($account)}", ['profil' => $account->profil]);
    }

    public function accountStatusChanged(User $account, bool $active, ?Model $subject = null): void
    {
        $verb = $active ? 'a réactivé' : 'a désactivé';

        $this->journal->record(
            ActivityEvent::AccountStatusChanged,
            $subject ?? $account,
            "{$verb} le compte {$this->accountLabel($account)}",
            ['active' => $active, 'profil' => $account->profil],
        );
    }

    public function accountPasswordSet(User $account, ?Model $subject = null): void
    {
        $this->journal->record(
            ActivityEvent::AccountPasswordSet,
            $subject ?? $account,
            "a défini un nouveau mot de passe pour le compte {$this->accountLabel($account)}",
            ['profil' => $account->profil],
        );
    }

    /** Le libellé est calculé AVANT la suppression : le compte n'existe plus ensuite. */
    public function accountDeleted(string $accountId, string $accountLabel): void
    {
        $this->journal->record(
            ActivityEvent::AccountDeleted,
            null,
            "a supprimé le compte {$accountLabel}",
            ['account_id' => $accountId],
        );
    }

    public function roleCreated(Role $role): void
    {
        $this->journal->record(ActivityEvent::RoleCreated, $role, "a créé le rôle « {$this->roleName($role)} »");
    }

    public function roleUpdated(Role $role): void
    {
        $this->journal->record(ActivityEvent::RoleUpdated, $role, "a modifié le rôle « {$this->roleName($role)} » et ses permissions");
    }

    public function roleDeleted(string $roleId, string $roleName): void
    {
        $this->journal->record(ActivityEvent::RoleDeleted, null, "a supprimé le rôle « {$roleName} »", ['role_id' => $roleId]);
    }

    public function roleName(Role $role): string
    {
        return $role->label ?: $role->name;
    }

    public function accountLabel(User $account): string
    {
        $profil = Profil::tryFrom((string) $account->profil)?->label();

        return trim(($profil ? mb_strtolower($profil).' de ' : 'de ').($account->name ?? $account->email ?? 'sans nom'));
    }
}
