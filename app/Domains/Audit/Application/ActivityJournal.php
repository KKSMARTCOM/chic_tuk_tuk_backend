<?php

namespace App\Domains\Audit\Application;

use App\Domains\Audit\Domain\ActivityEvent;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Models\GlossaryTerm;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Qui a fait quoi — le journal d'activité (2026-09-29).
 *
 * TOUT passe par ici, sur le modèle du `Notifier` : une méthode par événement, la phrase
 * écrite noir sur blanc. Répondre à « qu'est-ce qui est tracé ? » se fait en lisant ce
 * fichier, pas le dépôt entier.
 *
 * ## Où l'appeler
 *
 * ⚠️ Depuis les CONTRÔLEURS pour un geste fait par quelqu'un, pas depuis les actions.
 * C'est le contrôleur qui connaît l'intention : l'affectation d'un agent par
 * l'administrateur passe par `AcceptBooking`, exactement comme une course prise par
 * l'agent — tracer dans l'action écrirait « Koffi a accepté » quand Awa a affecté. Les
 * tâches planifiées, sans contrôleur, tracent depuis leur action, au nom du « Système ».
 *
 * Toujours APRÈS l'action réussie, jamais dedans : une ligne écrite dans une transaction
 * annulée raconterait ce qui n'a pas eu lieu.
 *
 * ## Ce qui est stocké
 *
 * `description` est la phrase SANS son auteur (« a affecté Koffi à la course
 * CTT-4F2A ») ; l'auteur est dans `properties.actor`, figé au moment de l'action — un
 * compte renommé ou supprimé ne réécrit pas l'histoire. Le front affiche « {actor}
 * {description} ». `properties.ip` quand l'action vient d'une requête.
 *
 * ## Deux étages (2026-12)
 *
 * La PLOMBERIE (`record()`, `changes()`, `money()`) sert à tous les domaines. Les méthodes
 * d'événement quittent ce fichier pour le `{Domaine}Journal` de leur domaine, au fil du
 * rangement (2026-12-04) : celles qui restent ici sont celles des domaines pas
 * encore rangés.
 *
 * ⚠️ Le journal n'échoue jamais bruyamment : une trace est un effet de bord, elle ne doit
 * pas pouvoir faire échouer une affectation ou un paiement. Les échecs vont au journal
 * applicatif.
 */
final class ActivityJournal
{
    public const SYSTEM = 'Système';

    // ----- Communiqués -------------------------------------------------------

    public function announcementSent(Announcement $announcement, int $recipients): void
    {
        $this->record(ActivityEvent::AnnouncementSent, $announcement,
            "a envoyé le communiqué « {$announcement->title} » à {$recipients} destinataire(s)",
            ['recipients' => $recipients]);
    }

    /** Une relance des non-lus, ou d'une sélection (2026-11-04) ; le mot reste dans `properties`. */
    public function announcementReminded(Announcement $announcement, int $recipients, bool $selection = false, ?string $note = null): void
    {
        $who = $selection ? 'destinataire(s) choisi(s)' : 'non-lu(s)';
        $this->record(ActivityEvent::AnnouncementReminded, $announcement,
            "a relancé {$recipients} {$who} du communiqué « {$announcement->title} »",
            ['recipients' => $recipients, 'selection' => $selection, 'note' => $note]);
    }

    public function announcementRecipientsAdded(Announcement $announcement, int $recipients): void
    {
        $this->record(ActivityEvent::AnnouncementRecipientsAdded, $announcement,
            "a ajouté {$recipients} destinataire(s) au communiqué « {$announcement->title} »",
            ['recipients' => $recipients]);
    }

    /** Sur le NOUVEAU brouillon, l'original dans `properties` (2026-11-04). */
    public function announcementDuplicated(Announcement $draft, Announcement $original): void
    {
        $this->record(ActivityEvent::AnnouncementDuplicated, $draft,
            "a dupliqué le communiqué « {$original->title} »",
            ['original_id' => $original->id]);
    }

    public function announcementWithdrawn(Announcement $announcement): void
    {
        $this->record(ActivityEvent::AnnouncementWithdrawn, $announcement,
            "a retiré le communiqué « {$announcement->title} »");
    }

    public function announcementDeleted(string $title): void
    {
        $this->record(ActivityEvent::AnnouncementDeleted, null,
            "a supprimé le brouillon de communiqué « {$title} »");
    }


    // ----- Le glossaire des propriétaires (2026-10-30) : jamais le texte d'une définition ------

    public function glossaryTermCreated(GlossaryTerm $term): void
    {
        $this->record(ActivityEvent::GlossaryTermCreated, $term, "a ajouté le terme « {$term->term} » au glossaire");
    }

    public function glossaryTermUpdated(GlossaryTerm $term): void
    {
        $this->record(ActivityEvent::GlossaryTermUpdated, $term, "a modifié le terme « {$term->term} » du glossaire");
    }

    public function glossaryTermVisibility(GlossaryTerm $term): void
    {
        $this->record($term->is_visible ? ActivityEvent::GlossaryTermShown : ActivityEvent::GlossaryTermHidden, $term,
            ($term->is_visible ? 'a montré' : 'a masqué')." le terme « {$term->term} » aux propriétaires");
    }

    public function glossaryTermDeleted(string $term): void
    {
        $this->record(ActivityEvent::GlossaryTermDeleted, null, "a supprimé le terme « {$term} » du glossaire");
    }

    // ----- Plomberie ---------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $properties
     * @param  string|null  $actor  l'auteur affiché ; par défaut, l'utilisateur de la requête,
     *                              sinon « Système ». Vide pour une ligne sans auteur.
     */
    public function record(
        ActivityEvent $event,
        ?Model $subject,
        string $description,
        array $properties = [],
        ?User $causer = null,
        ?string $actor = null,
    ): void {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
            $causer ??= $request?->user() instanceof User ? $request->user() : null;
            $actor ??= $causer?->name ?? self::SYSTEM;

            $entry = activity('activity')
                ->event($event->value)
                ->withProperties(array_filter([
                    'actor' => $actor,
                    'ip' => $request?->ip(),
                    ...$properties,
                ], fn ($value) => $value !== null && $value !== ''));

            if ($causer) {
                $entry->causedBy($causer);
            }
            if ($subject) {
                $entry->performedOn($subject);
            }

            $entry->log($description);
        } catch (\Throwable $e) {
            Log::error('Journal d\'activité : trace non écrite ('.$event->value.') : '.$e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Les seuls champs qui ont changé, avant et après.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{changes?: array<string, array{from: mixed, to: mixed}>}
     */
    public function changes(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) != $value) {
                $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
            }
        }

        return $changes ? ['changes' => $changes] : [];
    }

    public function money(mixed $amount): string
    {
        return number_format((float) $amount, 0, ',', ' ').' FCFA';
    }
}
