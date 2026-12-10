<?php

namespace Tests\Feature\Workforce;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Actions\FindCurrentDriver;
use App\Domains\Workforce\Application\Actions\ListPendingLeaveRequests;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les lectures des pauses sorties des contrôleurs : l'agent courant et la file des demandes. */
class LeaveReadActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_compte_agent_sans_fiche_est_refuse_en_409(): void
    {
        $user = User::factory()->profil(Profil::Driver)->create();

        try {
            app(FindCurrentDriver::class)($user);
            $this->fail('Un compte agent sans fiche aurait dû être refusé.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('DRIVER_PROFILE_MISSING', $e->errorCode);
        }
    }

    public function test_la_file_ne_montre_que_les_demandes_en_attente_les_plus_recentes_d_abord(): void
    {
        $driver = Driver::factory()->create();
        $old = LeaveRequest::factory()->pending()->for($driver)->create(['created_at' => now()->subHours(3)]);
        $newest = LeaveRequest::factory()->pending()->for($driver)->create(['created_at' => now()->subHour()]);
        $middle = LeaveRequest::factory()->pending()->for($driver)->create(['created_at' => now()->subHours(2)]);
        LeaveRequest::factory()->ongoing()->for($driver)->create();

        $queue = app(ListPendingLeaveRequests::class)();

        $this->assertSame([$newest->id, $middle->id, $old->id], array_map(fn ($d) => $d->id, $queue));
    }
}
