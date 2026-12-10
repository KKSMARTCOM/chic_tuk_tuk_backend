<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\BuildDriverDashboard;
use App\Domains\Booking\Application\Actions\ListAssignedBookings;
use App\Domains\Booking\Application\Actions\ListBookingHistory;
use App\Domains\Notification\Application\Actions\ListNotifications;
use App\Domains\Workforce\Application\Actions\ListDriverLeaves;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Identity\Domain\Models\User;
use Database\Seeders\AgentPresentationSeeder;
use Faker\Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\TestCase;

class AgentPresentationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_est_additif_rejouable_et_tourne_sans_faker(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');
        $agent = Driver::factory()->create();
        Driver::factory()->create();
        DriverContract::factory()->create([
            'driver_id' => $agent->id,
            'start_date' => now()->subMonths(6)->toDateString(),
            'status' => 'active',
        ]);
        Booking::factory()->create(['special_requests' => 'À conserver']);

        $utilisateursAvant = User::count();
        $coursesExistantes = Booking::where('special_requests', 'À conserver')->count();

        $this->app->bind(
            Generator::class,
            fn () => throw new RuntimeException('Faker ne doit pas être résolu par le seeder.')
        );

        $this->lancerPour($agent);
        $confirmee = Booking::where('special_requests', '[PRESENTATION] '.$agent->id.' confirmee')->firstOrFail();
        $confirmee->update([
            'pickup_date' => now()->addDays(90)->toDateString(),
            'pickup_time' => '23:00',
            'from_location' => 'Ancien départ',
            'to_location' => 'Ancienne destination',
        ]);
        $this->lancerPour($agent);

        $confirmee->refresh();
        $this->assertSame(now()->addDays(12)->toDateString(), $confirmee->pickup_date->toDateString());
        $this->assertSame('08:00', substr($confirmee->pickup_time, 0, 5));
        $this->assertSame('Togbin', $confirmee->from_location);
        $this->assertSame('Cotonou Centre', $confirmee->to_location);

        $dashboard = app(BuildDriverDashboard::class)($agent);
        $this->assertSame(2, $dashboard['confirmed_trips']);
        $this->assertSame(1, $dashboard['completed_trips']);
        $this->assertSame(1, $dashboard['cancelled_trips']);
        $this->assertSame(4250.0, $dashboard['earnings_today']);
        $this->assertCount(5, $dashboard['recent_available']);
        $this->assertCount(2, $dashboard['recent_assigned']);

        $this->assertSame(
            ['confirmed', 'confirmed', 'in_progress'],
            app(ListAssignedBookings::class)($agent->id)->pluck('status')->sort()->values()->all()
        );
        $this->assertSame(2, app(ListBookingHistory::class)($agent->id)->total());
        $this->assertSame(2, Notification::where('user_id', $agent->user_id)
            ->where('data->presentation_key', 'LIKE', 'presentation:'.$agent->id.':notification:%')
            ->count());
        [$notifications, $nonLues] = app(ListNotifications::class)($agent->user);
        $this->assertSame(2, $notifications->total());
        $this->assertSame(1, $nonLues);

        $pausesVisibles = app(ListDriverLeaves::class)($agent);
        $this->assertFalse($pausesVisibles['can_request']);
        $this->assertCount(1, $pausesVisibles['pending']);
        $this->assertNotNull($pausesVisibles['ongoing']);
        $this->assertCount(1, $pausesVisibles['history']);
        $this->assertCount(1, $pausesVisibles['rejected']);

        $this->assertSame(
            12,
            Booking::where('special_requests', 'LIKE', '[SCENARIO] '.$agent->id.' %')->count()
        );
        $this->assertSame(
            4,
            Booking::where('special_requests', 'LIKE', '[PRESENTATION] '.$agent->id.' %')->count()
        );
        $this->assertSame(
            ['annulee', 'confirmee', 'en_cours', 'terminee'],
            Booking::where('special_requests', 'LIKE', '[PRESENTATION] '.$agent->id.' %')
                ->orderBy('special_requests')
                ->pluck('special_requests')
                ->map(fn (string $value) => substr($value, strrpos($value, ' ') + 1))
                ->all()
        );
        $terminee = Booking::where('special_requests', '[PRESENTATION] '.$agent->id.' terminee')->firstOrFail();
        $commission = Commission::where('booking_id', $terminee->id)->firstOrFail();
        $this->assertSame($agent->id, $commission->driver_id);
        $this->assertSame(750.0, (float) $commission->amount);
        $this->assertSame('active', $commission->status);
        $this->assertSame($terminee->completed_at->toDateString(), $commission->date->toDateString());
        $this->assertSame(1, Commission::where('booking_id', $terminee->id)->count());

        $coursesAssignees = Booking::query()
            ->where('driver_id', $agent->id)
            ->whereIn('status', ['confirmed', 'in_progress'])
            ->get();
        $creneaux = $coursesAssignees->map(fn (Booking $booking) => implode('|', [
            $booking->pickup_date->toDateString(),
            substr($booking->pickup_time, 0, 5),
        ]));
        $trajetsPresentation = Booking::where('special_requests', 'LIKE', '[PRESENTATION] '.$agent->id.' %')
            ->get()
            ->map(fn (Booking $booking) => $booking->from_location.'|'.$booking->to_location);
        $enCours = Booking::where('special_requests', '[PRESENTATION] '.$agent->id.' en_cours')->firstOrFail();

        $this->assertCount($coursesAssignees->count(), $creneaux->unique());
        $this->assertCount(4, $trajetsPresentation->unique());
        $this->assertTrue($terminee->completed_at->lt($enCours->started_at));

        $pauses = LeaveRequest::where('driver_id', $agent->id)
            ->where('source', 'LIKE', 'presentation:'.$agent->id.':%');

        $this->assertSame(4, $pauses->count());
        $this->assertEqualsCanonicalizing(
            ['completed', 'ongoing', 'pending', 'rejected'],
            $pauses->pluck('status')->all()
        );
        $this->assertSame($coursesExistantes, Booking::where('special_requests', 'À conserver')->count());
        $this->assertSame($utilisateursAvant, User::count());
    }

    public function test_une_relance_preserve_statut_et_montants_des_courses_deja_marquees(): void
    {
        Carbon::setTestNow('2026-12-01 12:00:00');
        $agent = Driver::factory()->create();
        Driver::factory()->create();
        DriverContract::factory()->create([
            'driver_id' => $agent->id,
            'start_date' => now()->subMonths(6)->toDateString(),
            'status' => 'active',
        ]);

        $this->lancerPour($agent);

        $terminee = Booking::where('special_requests', '[PRESENTATION] '.$agent->id.' terminee')->firstOrFail();
        $terminee->update([
            'pickup_date' => now()->addDays(90)->toDateString(),
            'pickup_time' => '23:00',
            'from_location' => 'Ancien départ',
            'to_location' => 'Ancienne destination',
            'status' => 'cancelled',
            'commission' => 321,
            'driver_earning' => 987,
        ]);

        $this->lancerPour($agent);
        $terminee->refresh();

        $this->assertSame(now()->subHours(4)->toDateString(), $terminee->pickup_date->toDateString());
        $this->assertSame(now()->subHours(4)->format('H:i'), substr($terminee->pickup_time, 0, 5));
        $this->assertSame('Dantokpa', $terminee->from_location);
        $this->assertSame('Abomey-Calavi', $terminee->to_location);
        $this->assertSame('cancelled', $terminee->status);
        $this->assertSame(321.0, (float) $terminee->commission);
        $this->assertSame(987.0, (float) $terminee->driver_earning);
    }

    public function test_le_seeder_refuse_la_production_avant_toute_ecriture(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('est interdit en production');

            app(AgentPresentationSeeder::class)->run();
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    private function lancerPour(Driver $agent): void
    {
        $precedent = getenv('SCENARIO_DRIVER');
        putenv('SCENARIO_DRIVER='.$agent->id);

        try {
            $code = Artisan::call('db:seed', [
                '--class' => AgentPresentationSeeder::class,
                '--no-interaction' => true,
            ]);

            $this->assertSame(0, $code, Artisan::output());
        } finally {
            if ($precedent === false) {
                putenv('SCENARIO_DRIVER');
            } else {
                putenv('SCENARIO_DRIVER='.$precedent);
            }
        }

    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
