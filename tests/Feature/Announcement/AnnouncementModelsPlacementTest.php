<?php

namespace Tests\Feature\Announcement;

use App\Domains\Announcement\Domain\Enums\AnnouncementStatus;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use App\Domains\Announcement\Domain\Models\AnnouncementRecipient;
use App\Domains\Announcement\Domain\Rules\AnnouncementBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les communiqués vivent dans leur domaine, sans changer ce que la base stocke. */
class AnnouncementModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_modeles_des_communiques_vivent_dans_leur_domaine(): void
    {
        foreach ([Announcement::class, AnnouncementRecipient::class, AnnouncementAttachment::class] as $class) {
            $this->assertTrue(class_exists($class), $class);
            $this->assertFileDoesNotExist(app_path('Models/'.class_basename($class).'.php'));
        }
        $this->assertTrue(enum_exists(AnnouncementStatus::class));
        $this->assertTrue(class_exists(AnnouncementBody::class));
        $this->assertFileDoesNotExist(app_path('Domains/Announcement/Domain/AnnouncementStatus.php'));
        $this->assertFileDoesNotExist(app_path('Domains/Announcement/Domain/AnnouncementBody.php'));
    }

    public function test_l_alias_stocke_ne_change_pas(): void
    {
        $this->assertSame('announcement', (new Announcement)->getMorphClass());
    }

    public function test_les_fabriques_suivent(): void
    {
        $this->assertInstanceOf(Announcement::class, Announcement::factory()->create());
        $this->assertInstanceOf(AnnouncementRecipient::class, AnnouncementRecipient::factory()->create());
    }
}
