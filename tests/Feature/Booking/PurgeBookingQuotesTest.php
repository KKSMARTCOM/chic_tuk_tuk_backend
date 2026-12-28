<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Le fichier du devis s'efface 3 mois après la fin de la réservation, sauf abonnement renouvelé. */
class PurgeBookingQuotesTest extends TestCase
{
    use RefreshDatabase;

    private const DONE = ['remaining_days' => 0, 'makeup_go_count' => 0, 'makeup_return_count' => 0, 'status' => 'completed'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-28 03:35:00');
    }

    private function quoted(array $attributes, bool $subscription = false): Booking
    {
        $factory = $subscription ? Booking::factory()->subscriptionParent() : Booking::factory();
        $booking = $factory->create($attributes + ['quote_generated_at' => now()->subYear()]);
        $booking->update(['quote_path' => "quotes/{$booking->id}.pdf"]);
        Storage::disk('local')->put($booking->quote_path, '%PDF');

        return $booking;
    }

    private function assertErased(Booking $booking): void
    {
        Storage::disk('local')->assertMissing("quotes/{$booking->id}.pdf");
        $this->assertNull($booking->refresh()->quote_path);
        $this->assertNotNull($booking->quote_generated_at);
    }

    public function test_only_what_ended_more_than_three_months_ago_goes(): void
    {
        $oldRide = $this->quoted(['status' => 'completed', 'pickup_date' => '2026-09-27']);
        $oldCancelled = $this->quoted(['status' => 'cancelled', 'cancelled_at' => '2026-09-01', 'pickup_date' => '2026-09-02']);
        $oldSubscription = $this->quoted(self::DONE + ['pickup_date' => '2026-08-01', 'subscription_end_date' => '2026-09-20'], true);

        $kept = [
            $this->quoted(['status' => 'completed', 'pickup_date' => '2026-09-28']),
            $this->quoted(['status' => 'awaiting_client', 'pickup_date' => '2026-09-01']),
            $this->quoted(['status' => 'confirmed', 'pickup_date' => '2026-08-01', 'subscription_end_date' => '2026-09-01'], true),
        ];
        $renewed = $this->quoted(self::DONE + ['pickup_date' => '2026-08-01', 'subscription_end_date' => '2026-09-01'], true);
        Booking::factory()->subscriptionParent()->create(['renewed_from_id' => $renewed->id]);

        $this->artisan('app:purge-booking-quotes')->assertSuccessful();

        foreach ([$oldRide, $oldCancelled, $oldSubscription] as $booking) {
            $this->assertErased($booking);
        }
        foreach ([...$kept, $renewed] as $booking) {
            Storage::disk('local')->assertExists($booking->quote_path);
            $this->assertNotNull($booking->refresh()->quote_path);
        }
        $this->assertSame('a effacé 3 devis de réservations terminées', DB::table('activity_log')->where('event', 'booking.quotes_purged')->value('description'));
    }

    /** Un effacement qui échoue se retente la nuit suivante. */
    public function test_a_file_still_there_is_tried_again(): void
    {
        $booking = $this->quoted(['status' => 'completed', 'pickup_date' => '2026-08-01']);
        Storage::shouldReceive('disk')->with('local')->andReturnSelf();
        Storage::shouldReceive('delete')->andReturnFalse();
        Storage::shouldReceive('exists')->andReturnTrue();

        $this->artisan('app:purge-booking-quotes')->assertSuccessful();

        $this->assertNotNull($booking->refresh()->quote_path);
    }

    public function test_it_runs_every_night(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('app:purge-booking-quotes')->assertSuccessful();
    }
}
