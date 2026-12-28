<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Générer, télécharger et perdre le devis d'une réservation. */
class BookingQuoteApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-28 09:42:00');
    }

    private function asAdmin(array $permissions = ['view-bookings', 'create-bookings', 'edit-bookings', 'delete-bookings']): self
    {
        $admin = User::factory()->profil(Profil::Admin)->create();
        $admin->givePermissionTo(array_map(fn ($p) => Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']), $permissions));
        Sanctum::actingAs($admin, ['admin']);

        return $this;
    }

    private function url(Booking $booking, string $suffix = '/quote-document'): string
    {
        return "/api/v1/admin/bookings/{$booking->id}{$suffix}";
    }

    private function quoted(array $attributes = []): Booking
    {
        $booking = Booking::factory()->create($attributes);
        $this->asAdmin()->postJson($this->url($booking))->assertOk();

        return $booking->refresh();
    }

    public function test_a_quote_is_generated_then_read(): void
    {
        $booking = Booking::factory()->create(['status' => 'awaiting_client']);
        $this->asAdmin()->getJson($this->url($booking, ''))->assertOk()
            ->assertJsonPath('quote_state', 'none')->assertJsonPath('can_generate_quote', true);

        $this->postJson($this->url($booking))->assertOk()
            ->assertJsonPath('quote_state', 'ready')
            ->assertJsonPath('quote_generated_at', '2026-12-28T09:42:00+00:00');

        Storage::disk('local')->assertExists($booking->refresh()->quote_path);
        $file = $this->get($this->url($booking))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString("devis-{$booking->booking_number}.pdf", $file->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $file->getContent());
        $this->assertSame(1, DB::table('activity_log')->where('event', 'booking.quote_generated')->count());
    }

    public function test_generating_again_replaces_the_date(): void
    {
        $booking = $this->quoted();
        $first = $booking->quote_path;
        $this->travel(2)->days();

        $this->asAdmin()->postJson($this->url($booking))->assertOk()->assertJsonPath('quote_generated_at', '2026-12-30T09:42:00+00:00');
        // Un nom neuf à chaque fois : effacer l'ancien ne peut pas emporter le nouveau.
        $this->assertNotSame($first, $booking->refresh()->quote_path);
        $this->assertSame([$booking->quote_path], Storage::disk('local')->allFiles('quotes'));
    }

    public function test_a_missing_quote_and_an_erased_one_are_told_apart(): void
    {
        $this->asAdmin()->getJson($this->url(Booking::factory()->create()))->assertNotFound()->assertJsonPath('code', 'QUOTE_NOT_GENERATED');

        $purged = Booking::factory()->create(['quote_generated_at' => now()]);
        $this->getJson($this->url($purged))->assertStatus(410)->assertJsonPath('code', 'QUOTE_EXPIRED');
        $this->getJson($this->url($purged, ''))->assertJsonPath('quote_state', 'expired');

        $lost = $this->quoted();
        Storage::disk('local')->delete($lost->quote_path);
        $this->getJson($this->url($lost))->assertStatus(410);
        $this->getJson($this->url($lost, ''))->assertJsonPath('quote_state', 'expired');
        $this->postJson($this->url($lost))->assertOk()->assertJsonPath('quote_state', 'ready');
    }

    public function test_some_bookings_have_no_quote(): void
    {
        $parent = Booking::factory()->subscriptionParent()->create();
        $refused = [
            Booking::factory()->returnOf(Booking::factory()->create())->create(),
            Booking::factory()->subscriptionChild($parent)->create(),
            Booking::factory()->create(['status' => 'cancelled']),
            Booking::factory()->create(['status' => 'expired']),
        ];

        $this->asAdmin();
        foreach ($refused as $booking) {
            $this->postJson($this->url($booking))->assertStatus(409)->assertJsonPath('code', 'QUOTE_NOT_AVAILABLE');
            $this->getJson($this->url($booking, ''))->assertJsonPath('can_generate_quote', false);
        }
    }

    public function test_the_permissions(): void
    {
        $booking = $this->quoted();

        $this->asAdmin(['view-bookings'])->postJson($this->url($booking))->assertForbidden();
        $this->asAdmin(['view-bookings'])->get($this->url($booking))->assertOk();
        $this->asAdmin(['create-bookings'])->getJson($this->url($booking))->assertForbidden();
        $this->asAdmin(['create-bookings'])->postJson($this->url($booking))->assertOk();
    }

    public function test_editing_the_booking_forgets_its_quote(): void
    {
        $booking = $this->quoted(['from_lng' => 2.38, 'from_lat' => 6.36, 'to_lng' => 2.35, 'to_lat' => 6.37, 'pickup_date' => '2027-01-04']);

        $this->asAdmin()->putJson($this->url($booking, ''), [
            'phone' => '+22997000000', 'from_location' => 'Agla', 'to_location' => 'Fidjrossè',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => '2027-01-04', 'pickup_time' => '08:00', 'base_price' => 9000,
        ])->assertOk()->assertJsonPath('quote_state', 'none');

        $this->assertSame([], Storage::disk('local')->allFiles('quotes'));
        $this->assertNull($booking->refresh()->quote_generated_at);
    }

    public function test_deleting_the_booking_deletes_its_quote(): void
    {
        $booking = $this->quoted();
        $booking->update(['status' => 'cancelled']);

        $this->asAdmin()->deleteJson($this->url($booking, ''))->assertNoContent();

        $this->assertSame([], Storage::disk('local')->allFiles('quotes'));
    }
}
