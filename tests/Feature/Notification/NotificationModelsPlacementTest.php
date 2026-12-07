<?php

namespace Tests\Feature\Notification;

use App\Domains\Notification\Domain\Models\FcmToken;
use App\Domains\Notification\Domain\Models\Notification;
use Tests\TestCase;

/** Les modèles de Notification vivent dans leur domaine, sous les mêmes alias stockés (2026-12). */
class NotificationModelsPlacementTest extends TestCase
{
    public function test_les_modeles_de_notification_vivent_dans_leur_domaine(): void
    {
        $this->assertTrue(class_exists(Notification::class));
        $this->assertTrue(class_exists(FcmToken::class));
        $this->assertFileDoesNotExist(app_path('Models/Notification.php'));
        $this->assertFileDoesNotExist(app_path('Models/FcmToken.php'));
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('notification', (new Notification)->getMorphClass());
        $this->assertSame('fcm_token', (new FcmToken)->getMorphClass());
    }
}
