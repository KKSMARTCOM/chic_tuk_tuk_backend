<?php

namespace Tests\Feature\Announcement;

use App\Domains\Announcement\Application\Actions\ShowMyAnnouncement;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Announcement\Domain\Models\AnnouncementRecipient;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ouvrir un communiqué reçu, hors du contrôleur (2026-12). */
class ShowMyAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_destinataire_lit_son_communique_et_le_marque_lu(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create();
        $announcement = Announcement::factory()->sent()->create(['body' => '**Casque**']);
        $announcement->attachments()->create(['original_name' => 'reglement.pdf', 'mime_type' => 'application/pdf', 'size' => 8, 'path' => 'announcements/x/a.pdf']);
        $recipient = AnnouncementRecipient::factory()->for($announcement)->create(['user_id' => $user->id]);

        $data = app(ShowMyAnnouncement::class)($user, $announcement->id);

        $this->assertSame("<p><strong>Casque</strong></p>\n", $data->bodyHtml);
        $this->assertNotNull($data->readAt);
        $this->assertNotNull($recipient->fresh()->read_at);
        $this->assertSame('reglement.pdf', $data->attachments[0]->originalName);
    }

    public function test_un_communique_retire_repond_410(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create();
        $withdrawn = Announcement::factory()->withdrawn()->create();
        AnnouncementRecipient::factory()->for($withdrawn)->create(['user_id' => $user->id]);

        try {
            app(ShowMyAnnouncement::class)($user, $withdrawn->id);
            $this->fail('un communiqué retiré ne s\'ouvre pas');
        } catch (ApiException $e) {
            $this->assertSame(410, $e->status);
            $this->assertSame('ANNOUNCEMENT_WITHDRAWN', $e->errorCode);
        }
    }

    public function test_le_communique_d_un_autre_est_introuvable(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create();
        $notMine = Announcement::factory()->sent()->create();

        $this->expectException(ModelNotFoundException::class);
        app(ShowMyAnnouncement::class)($user, $notMine->id);
    }
}
