<?php

namespace Tests\Feature\Notification;

use App\Domains\Notification\Application\NotificationChannel;
use App\Domains\Notification\Application\PushSender;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

/**
 * La plomberie des notifications (2026-12) : un envoi en échec ne casse jamais l'action.
 */
class NotificationChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_envoi_en_echec_ne_casse_rien(): void
    {
        $push = Mockery::mock(PushSender::class);
        $push->shouldReceive('sendToUser')->andThrow(new \RuntimeException('FCM en panne'));
        $this->app->instance(PushSender::class, $push);
        Log::spy();

        app(NotificationChannel::class)->vers(User::factory()->create(), 'T', 'M', 'info', null);

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($message) => str_contains($message, 'FCM en panne'));
    }

    public function test_un_destinataire_absent_n_envoie_rien(): void
    {
        $push = Mockery::mock(PushSender::class);
        $push->shouldNotReceive('sendToUser');
        $this->app->instance(PushSender::class, $push);

        app(NotificationChannel::class)->vers(null, 'T', 'M', 'info', null);

        $this->assertTrue(true);
    }

    /** Une notification part APRÈS la transaction : un retour en arrière n'envoie rien. */
    public function test_une_transaction_annulee_n_envoie_rien(): void
    {
        $user = User::factory()->create();
        $push = Mockery::mock(PushSender::class);
        $push->shouldNotReceive('sendToUser');
        $this->app->instance(PushSender::class, $push);

        try {
            DB::transaction(function () use ($user) {
                app(NotificationChannel::class)->vers($user, 'T', 'M', 'info', null);
                throw new \RuntimeException('panne après l’envoi');
            });
        } catch (\RuntimeException) {
        }

        $this->assertTrue(true);
    }

    public function test_une_transaction_validee_envoie_apres_coup(): void
    {
        $user = User::factory()->create();
        $push = Mockery::mock(PushSender::class);
        $push->shouldReceive('sendToUser')->once();
        $this->app->instance(PushSender::class, $push);

        DB::transaction(fn () => app(NotificationChannel::class)->vers($user, 'T', 'M', 'info', null));

        $this->assertTrue(true);
    }
}
