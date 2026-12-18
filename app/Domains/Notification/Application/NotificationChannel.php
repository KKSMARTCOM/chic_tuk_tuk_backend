<?php

namespace App\Domains\Notification\Application;

use App\Domains\Identity\Domain\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * La plomberie des notifications (2026-12) : l'acheminement vers un utilisateur, les
 * administrateurs ou les agents, « jamais d'échec bruyant », et la mise en forme commune.
 *
 * Les méthodes d'ÉVÉNEMENT (qui est prévenu de quoi) vivent dans le `{Domaine}Notifications`
 * de chaque domaine, sous `Application/Notifications/` (2026-12). Noms français gardés tels
 * qu'ils étaient dans l'ancien `Notifier`.
 */
final class NotificationChannel
{
    public function __construct(private readonly PushSender $push) {}

    /** Pour un envoi qui porte une charge à lui (communiqués). */
    public function push(): PushSender
    {
        return $this->push;
    }

    // ----- Acheminement ------------------------------------------------------

    public function vers(?User $destinataire, string $titre, string $message, string $ton, ?string $url): void
    {
        // Un destinataire absent — agent dont le compte a été supprimé, véhicule sans
        // propriétaire — ne doit pas faire échouer l'action métier.
        if (! $destinataire) {
            return;
        }

        $this->sansCasser(fn () => $this->push->sendToUser($destinataire, $titre, $message, $this->charge($ton, $url)));
    }

    public function versLesAdmins(string $titre, string $message, string $ton, ?string $url = null): void
    {
        $this->sansCasser(function () use ($titre, $message, $ton, $url) {
            $this->administrateurs()->each(
                fn (User $admin) => $this->push->sendToUser($admin, $titre, $message, $this->charge($ton, $url))
            );
        });
    }

    /** @param  array<string, string>  $extra  des clés de plus dans la charge */
    public function versLesAgents(string $titre, string $message, string $ton, ?string $url = null, array $extra = []): void
    {
        // Délégué au service, qui sait charger les jetons de tous les agents en une requête.
        $this->sansCasser(fn () => $this->push->sendToDrivers($titre, $message, [...$this->charge($ton, $url), ...$extra]));
    }

    /**
     * Exécute un envoi sans jamais laisser remonter d'exception.
     *
     * ⚠️ Une notification est un EFFET DE BORD. Elle ne doit jamais empêcher d'accepter
     * une course, de valider une pause ou d'enregistrer un paiement. Le risque est
     * concret : ces actions tournent dans des transactions, et une exception ici
     * annulerait l'opération métier tout entière.
     *
     * L'échec part au journal, où il reste trouvable — le silence complet cacherait une
     * chaîne de notification cassée, ce qui est précisément arrivé pendant des mois avec
     * `FcmToken`.
     *
     * ⚠️ L'envoi attend la fin de la transaction en cours (`DB::afterCommit`, 2026-12-18) : une
     * action annulée par un retour en arrière ne prévient personne. Hors transaction, il part
     * aussitôt.
     */
    public function sansCasser(callable $envoi): void
    {
        DB::afterCommit(function () use ($envoi) {
            try {
                $envoi();
            } catch (\Throwable $e) {
                Log::error('Notification non envoyée : '.$e->getMessage(), ['exception' => $e]);
            }
        });
    }

    /** @return Collection<int, User> */
    public function administrateurs(): Collection
    {
        // ⚠️ Sur le PROFIL, et non sur le rôle. Les noms de rôles diffèrent entre local
        // et production, et `lecteur` — libellé « Utilisateur » en ligne — porte 27
        // permissions d'écriture : c'est bien un administrateur au sens de cette table.
        return User::where('profil', 'admin')->with('fcmTokens')->get();
    }

    /** @return array<string, mixed> */
    public function charge(string $ton, ?string $url): array
    {
        return array_filter([
            'type' => $ton,
            'url' => $url,
        ], fn ($v) => $v !== null);
    }

    // ----- Mise en forme -----------------------------------------------------

    public function nomDe(?User $user): string
    {
        return $user?->name ?: 'Un agent';
    }

    /** Le numéro du véhicule — colonne `vehicle_number`, il n'y a pas de plaque en base. */
    public function immatriculation(?object $vehicule): string
    {
        return $vehicule?->vehicle_number ? 'Le véhicule '.$vehicule->vehicle_number : 'Votre véhicule';
    }

    public function jour(mixed $date): string
    {
        if (! $date) {
            return 'une date non précisée';
        }

        return Carbon::parse($date)->format('d/m/Y');
    }

    public function montant(mixed $valeur): string
    {
        return number_format((float) $valeur, 0, ',', ' ').' FCFA';
    }

    public function libellePaiement(?string $type): string
    {
        return match ($type) {
            'commission' => 'commission',
            'contract' => 'versement de contrat',
            'bonus' => 'prime',
            default => 'paiement',
        };
    }
}
