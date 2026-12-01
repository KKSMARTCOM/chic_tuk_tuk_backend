<?php

namespace Tests\Feature\Finance;

use App\Models\Booking;
use App\Models\Commission;
use App\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconcileMissingDriverCommissionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_run_previews_candidates_without_writing(): void
    {
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->completed($driver)->create([
            'commission' => 150,
            'driver_earning' => 850,
            'completed_at' => '2026-06-13 00:31:08',
        ]);

        $this->artisan('finance:reconcile-missing-commissions')
            ->expectsOutputToContain($booking->booking_number)
            ->expectsOutputToContain('150 FCFA')
            ->expectsOutputToContain('Aucune écriture effectuée')
            ->assertSuccessful();

        $this->assertDatabaseMissing('commissions', ['booking_id' => $booking->id]);
    }

    public function test_apply_creates_active_commissions_once_and_skips_invalid_candidates(): void
    {
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->completed($driver)->create([
            'commission' => 150,
            'driver_earning' => 850,
            'completed_at' => '2026-06-13 00:31:08',
        ]);
        $noDriver = Booking::factory()->create([
            'status' => 'completed',
            'driver_id' => null,
            'commission' => 100,
            'completed_at' => now(),
        ]);
        $noCompletionDate = Booking::factory()->completed($driver)->create([
            'commission' => 200,
            'completed_at' => null,
        ]);
        $pending = Booking::factory()->create([
            'status' => 'pending',
            'driver_id' => $driver->id,
            'commission' => 300,
        ]);
        $alreadyRecorded = Booking::factory()->completed($driver)->create([
            'commission' => 400,
        ]);
        Commission::create([
            'driver_id' => $driver->id,
            'booking_id' => $alreadyRecorded->id,
            'amount' => 400,
            'date' => $alreadyRecorded->completed_at->toDateString(),
            'status' => 'active',
        ]);

        $this->artisan('finance:reconcile-missing-commissions', ['--apply' => true])
            ->expectsOutputToContain('1 commission(s) créée(s).')
            ->expectsOutputToContain('2 course(s) ignorée(s)')
            ->assertSuccessful();

        $commission = Commission::where('booking_id', $booking->id)->firstOrFail();
        $this->assertSame($driver->id, $commission->driver_id);
        $this->assertSame(150.0, (float) $commission->amount);
        $this->assertSame('active', $commission->status);
        $this->assertSame('2026-06-13', $commission->date->toDateString());
        $this->assertSame(1, Commission::where('booking_id', $booking->id)->count());
        $this->assertDatabaseMissing('commissions', ['booking_id' => $noDriver->id]);
        $this->assertDatabaseMissing('commissions', ['booking_id' => $noCompletionDate->id]);
        $this->assertDatabaseMissing('commissions', ['booking_id' => $pending->id]);

        $this->artisan('finance:reconcile-missing-commissions', ['--apply' => true])
            ->expectsOutputToContain('2 course(s), pour un total de 300 FCFA.')
            ->expectsOutputToContain('0 commission(s) créée(s).')
            ->assertSuccessful();
        $this->assertSame(1, Commission::where('booking_id', $booking->id)->count());
    }
}
