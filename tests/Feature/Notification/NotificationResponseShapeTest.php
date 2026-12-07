<?php

namespace Tests\Feature\Notification;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 10 routes de Notification ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/notification-responses`,
 * statut compris. Les six routes sans corps sont vérifiées par `assertNoContent()` (204, corps
 * vide), comme dans les instantanés d'Identity et de Booking. Horloge fixée, chaque notification créée à une
 * minute distincte pour que l'ordre de la liste ne dépende pas du hasard.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class NotificationResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'notification-responses';

    private User $driver;

    private string $driverToken;

    private User $other;

    private Notification $read;

    private Notification $unread;

    private Notification $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-07 08:00:00');

        $this->driver = $this->account(Profil::Driver, 'Koffi Agent', 'koffi@chictuktuk.com');
        $this->driverToken = $this->login('koffi@chictuktuk.com');
        $this->other = $this->account(Profil::Client, 'Ama Cliente', 'ama@chictuktuk.com');

        // Seize notifications anciennes, pour qu'une page 2 existe (15 par page).
        for ($i = 1; $i <= 16; $i++) {
            $this->notify($this->driver, "Ancienne {$i}", read: true, minutesAgo: 600 - $i);
        }

        $free = Booking::factory()->create(['status' => 'pending', 'driver_id' => null]);
        $this->notify($this->driver, 'Nouvelle réservation disponible', read: false, minutesAgo: 30,
            data: ['kind' => Notification::KIND_BOOKING_AVAILABLE, 'booking_id' => $free->id, 'url' => '/driver/available']);
        // Course introuvable : la notification reste cachée, liste et compteur.
        $this->notify($this->driver, 'Course déjà prise', read: false, minutesAgo: 20,
            data: ['kind' => Notification::KIND_BOOKING_AVAILABLE, 'booking_id' => (string) Str::uuid()]);
        $this->read = $this->notify($this->driver, 'Paiement validé', read: true, minutesAgo: 10, type: 'success');
        $this->unread = $this->notify($this->driver, 'Pause validée', read: false, minutesAgo: 5, data: ['url' => '/driver/leaves']);
        $this->foreign = $this->notify($this->other, 'Pas pour vous', read: false, minutesAgo: 1);
    }

    public function test_lectures(): void
    {
        $this->snapshot(self::DIR, 'index', $this->me()->getJson('/api/v1/notifications'));
        $this->snapshot(self::DIR, 'index-unread', $this->me()->getJson('/api/v1/notifications?filter=unread'));
        $this->snapshot(self::DIR, 'index-page-2', $this->me()->getJson('/api/v1/notifications?page=2'));
        $this->snapshot(self::DIR, 'preferences', $this->me()->getJson('/api/v1/notifications/preferences'));
    }

    public function test_ecritures(): void
    {
        $this->me()->patchJson("/api/v1/notifications/{$this->unread->id}/read")->assertNoContent();
        $this->me()->patchJson("/api/v1/notifications/{$this->read->id}/unread")->assertNoContent();
        $this->me()->deleteJson("/api/v1/notifications/{$this->read->id}")->assertNoContent();
        $this->me()->patchJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->snapshot(self::DIR, 'destroy-read', $this->me()->deleteJson('/api/v1/notifications/read'));
        $this->snapshot(self::DIR, 'preferences-update', $this->me()->patchJson('/api/v1/notifications/preferences', ['email_notifications' => false]));
        $this->me()->postJson('/api/v1/notifications/devices', ['token' => 'jeton-fcm-essai'])->assertNoContent();
        $this->me()->deleteJson('/api/v1/notifications/devices', ['token' => 'jeton-fcm-essai'])->assertNoContent();
    }

    public function test_refus(): void
    {
        $this->snapshot(self::DIR, 'refus-read-foreign', $this->me()->patchJson("/api/v1/notifications/{$this->foreign->id}/read"));
        $this->snapshot(self::DIR, 'refus-destroy-foreign', $this->me()->deleteJson("/api/v1/notifications/{$this->foreign->id}"));
        $this->snapshot(self::DIR, 'refus-device-too-long', $this->me()->postJson('/api/v1/notifications/devices', ['token' => str_repeat('a', 256)]));
        $this->snapshot(self::DIR, 'refus-preferences-invalid', $this->me()->patchJson('/api/v1/notifications/preferences', ['push_notifications' => 'oui']));

        Auth::forgetGuards();
        $this->snapshot(self::DIR, 'refus-sans-jeton', $this->withHeaders(['Authorization' => ''])->getJson('/api/v1/notifications'));
    }

    // ----- Données -----------------------------------------------------------

    private function account(Profil $profil, string $name, string $email): User
    {
        return User::factory()->profil($profil)->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('bon-mot-de-passe'),
        ]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'bon-mot-de-passe'])->json('token');
    }

    /** @param  array<string, mixed>|null  $data */
    private function notify(User $user, string $title, bool $read, int $minutesAgo, ?array $data = null, string $type = 'info'): Notification
    {
        $notification = Notification::create([
            'user_id' => $user->id, 'title' => $title, 'message' => "Message : {$title}",
            'type' => $type, 'is_read' => $read, 'data' => $data,
        ]);
        $at = now()->subMinutes($minutesAgo);
        $notification->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $notification;
    }

    private function me(): self
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$this->driverToken}");
    }
}
