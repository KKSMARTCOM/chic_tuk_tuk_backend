<?php

namespace Tests\Feature\Workforce;

use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Application\Actions\RemindOverdueProvisionalStarts;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\TestCase;

/** Chaque matin, les administrateurs sont prévenus des débuts d'agent prévus et passés sans confirmation. */
class RemindOverdueProvisionalStartsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        // 08:00 au Bénin le mercredi 9 décembre.
        Carbon::setTestNow('2026-12-09 07:00:00');
        User::factory()->profil(Profil::Admin)->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function contract(string $startDate, bool $provisional = true, string $status = 'active'): DriverContract
    {
        $owner = User::factory()->profil(Profil::Owner)->create();
        $vehicle = Vehicle::factory()->create(['owner_id' => $owner->id]);
        $vehicleContract = VehicleContract::factory()->forVehicle($vehicle)->create(['status' => 'pending', 'start_date' => null]);
        $factory = DriverContract::factory()->forVehicleContract($vehicleContract);
        if ($provisional) {
            $factory = $factory->provisional();
        }

        return $factory->create(['driver_id' => Driver::factory()->create()->id, 'start_date' => $startDate, 'status' => $status]);
    }

    public function test_overdue_provisional_contracts_are_reminded_once_each(): void
    {
        $first = $this->contract('2026-12-08');
        $second = $this->contract('2026-12-01');

        $count = app(RemindOverdueProvisionalStarts::class)();

        $this->assertSame(2, $count);
        $urls = Notification::all()->map(fn (Notification $n) => $n->data['url'] ?? null)->sort()->values()->all();
        $expected = collect(["/admin/driver-contracts/{$first->id}", "/admin/driver-contracts/{$second->id}"])->sort()->values()->all();
        $this->assertSame($expected, $urls);
    }

    public function test_today_future_and_confirmed_contracts_are_not_reminded(): void
    {
        $this->contract('2026-12-09');
        $this->contract('2026-12-15');
        $this->contract('2026-12-01', provisional: false);
        $this->contract('2026-11-01', status: 'completed');

        $this->assertSame(0, app(RemindOverdueProvisionalStarts::class)());
        $this->assertSame(0, Notification::count());
    }

    public function test_the_command_runs_the_reminder(): void
    {
        $this->contract('2026-12-08');

        $this->artisan('app:remind-overdue-provisional-starts')->assertSuccessful();

        $this->assertSame(1, Notification::count());
    }

    public function test_the_command_is_scheduled_at_8_benin_time(): void
    {
        Artisan::all();
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $e) => str_contains((string) $e->command, 'app:remind-overdue-provisional-starts'));
        $this->assertNotNull($event);

        $this->travelTo(Carbon::parse('2026-12-09 07:00:00', 'UTC'));
        $this->assertTrue($event->isDue($this->app));

        $this->travelTo(Carbon::parse('2026-12-09 08:00:00', 'UTC'));
        $this->assertFalse($event->isDue($this->app));

        // Samedi aussi : la date passe le week-end comme en semaine.
        $this->travelTo(Carbon::parse('2026-12-12 07:00:00', 'UTC'));
        $this->assertTrue($event->isDue($this->app));
    }
}
