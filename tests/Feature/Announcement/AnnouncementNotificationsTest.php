<?php

namespace Tests\Feature\Announcement;

use App\Domains\Announcement\Application\Jobs\DeliverAnnouncement;
use App\Domains\Announcement\Application\Notifications\AnnouncementNotifications;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Announcement\Domain\Models\AnnouncementRecipient;
use App\Domains\Notification\Domain\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Qui est prévenu d'un communiqué, sorti du `Notifier` (2026-12) : vérifié PAR la tâche de
 * remise, qui est ce qui l'appelle vraiment.
 */
class AnnouncementNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_remise_previent_le_destinataire(): void
    {
        Mail::fake();
        $announcement = Announcement::factory()->sent()->create(['title' => 'Casque obligatoire']);
        $recipient = AnnouncementRecipient::factory()->for($announcement)->create();

        (new DeliverAnnouncement($announcement->id, [$recipient->id]))->handle(app(AnnouncementNotifications::class));

        $notification = Notification::where('user_id', $recipient->user_id)->sole();
        $this->assertSame('Nouveau communiqué', $notification->title);
        $this->assertSame('Casque obligatoire', $notification->message);
        $this->assertSame("/announcements/{$announcement->id}", $notification->data['url']);
        $this->assertSame($announcement->id, $notification->data['announcement_id']);
    }

    public function test_la_relance_dit_rappel_et_porte_le_mot(): void
    {
        Mail::fake();
        $announcement = Announcement::factory()->sent()->create([
            'title' => 'Casque obligatoire', 'last_reminded_at' => now(), 'last_reminder_note' => 'Avant lundi.',
        ]);
        $recipient = AnnouncementRecipient::factory()->for($announcement)->create(['created_at' => now()->subDay()]);

        (new DeliverAnnouncement($announcement->id, [$recipient->id], true, false, $announcement->last_reminded_at->toIso8601String()))
            ->handle(app(AnnouncementNotifications::class));

        $notification = Notification::where('user_id', $recipient->user_id)->sole();
        $this->assertSame('Rappel : Casque obligatoire', $notification->title);
        $this->assertSame('Avant lundi.', $notification->message);
    }

    public function test_le_notifier_n_existe_plus(): void
    {
        $this->assertFalse(class_exists('App\\Domains\\Notification\\Application\\Notifier'));
    }
}
