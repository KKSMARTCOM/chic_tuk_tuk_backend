<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\ChangeBookingStatus;
use App\Domains\Booking\Application\Actions\ExpireStaleBookings;
use App\Domains\Booking\Application\Actions\UpdateAdminBooking;
use App\Domains\Booking\Application\Data\UpdateAdminBookingData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Application\PushSender;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Une réservation « En attente du client » (2026-12-28) : saisie pour un devis, elle reste cachée des
 * agents jusqu'à l'accord du client.
 */
class AwaitingClientTest extends TestCase
{
    use RefreshDatabase;

    private Driver $driver;

    private int $sentToDrivers = 0;

    private int $sentToUsers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 09:42:00');
        $this->mock(PushSender::class, function ($mock) {
            $mock->shouldReceive('sendToDrivers')->andReturnUsing(function () {
                $this->sentToDrivers++;
            });
            $mock->shouldReceive('sendToUser')->andReturnUsing(function () {
                $this->sentToUsers++;
            });
        });
        Http::fake(['api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]])]);
        $this->driver = Driver::factory()->create();
        $this->driver->user->givePermissionTo($this->permissions(['view-bookings', 'edit-bookings']));
    }

    private function permissions(array $names): array
    {
        return array_map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']), $names);
    }

    private function asAdmin(array $permissions = ['view-bookings', 'create-bookings', 'edit-bookings', 'delete-bookings', 'view-dashboard']): self
    {
        $admin = User::factory()->profil(Profil::Admin)->create();
        $admin->givePermissionTo($this->permissions($permissions));
        Sanctum::actingAs($admin, ['admin']);

        return $this;
    }

    private function asDriver(): self
    {
        Sanctum::actingAs($this->driver->user, ['driver']);

        return $this;
    }

    /** Lundi 4 janvier 2027, 07:00, 1 500 F. */
    private function body(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Awa Dossou', 'phone' => '+22997000000',
            'from_location' => 'Cadjehoun', 'to_location' => 'Fidjrosse',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => '2027-01-04', 'pickup_time' => '07:00', 'base_price' => 1500,
            'awaiting_client' => true,
        ], $extra);
    }

    private function subscription(array $extra = []): array
    {
        return $this->body(array_merge(['days' => 5, 'circulation_days' => [1, 2, 3, 4, 5], 'round_trip' => true, 'return_time' => '09:00'], $extra));
    }

    private function book(array $body): string
    {
        return $this->asAdmin()->postJson('/api/v1/admin/bookings', $body)->assertCreated()->json('id');
    }

    /** @return list<string> */
    private function statuses(string $id): array
    {
        return Booking::where('id', $id)->orWhere('parent_booking_id', $id)->pluck('status')->all();
    }

    public function test_a_booking_awaiting_the_client_notifies_nobody(): void
    {
        $id = $this->book($this->body());

        $this->assertSame(['awaiting_client'], $this->statuses($id));
        $this->assertSame([0, 0], [$this->sentToDrivers, $this->sentToUsers]);
        $this->assertStringNotContainsString($id, $this->asDriver()->getJson('/api/v1/driver/bookings/available')->assertOk()->getContent());
        $this->assertContains($this->asDriver()->postJson("/api/v1/driver/bookings/{$id}/accept")->status(), [404, 409]);
        $this->assertSame(['awaiting_client'], $this->statuses($id));
    }

    public function test_the_return_ride_waits_too(): void
    {
        $this->assertSame(['awaiting_client', 'awaiting_client'], $this->statuses($this->book($this->body(['round_trip' => true, 'return_time' => '17:00']))));
        $this->assertSame(['awaiting_client', 'awaiting_client'], $this->statuses($this->book($this->subscription())));
    }

    public function test_without_the_box_nothing_changes(): void
    {
        $id = $this->book($this->body(['awaiting_client' => false]));

        $this->assertSame(['pending'], $this->statuses($id));
        $this->assertSame(1, $this->sentToDrivers);
    }

    public function test_it_can_be_edited_but_not_assigned(): void
    {
        $id = $this->book($this->body());

        $this->asAdmin()->getJson("/api/v1/admin/bookings/{$id}")->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('can_assign_driver', false)
            ->assertJsonPath('allowed_statuses', ['cancelled']);
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/assign-driver", ['driver_id' => $this->driver->id])
            ->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_ASSIGNABLE');
    }

    public function test_adding_a_return_while_waiting_keeps_the_status(): void
    {
        $id = $this->book($this->body());

        $this->asAdmin()->putJson("/api/v1/admin/bookings/{$id}", $this->body(['round_trip' => true, 'return_time' => '17:00']))->assertOk();

        $this->assertSame(['awaiting_client', 'awaiting_client'], $this->statuses($id));
    }

    public function test_renewing_never_waits(): void
    {
        $source = Booking::factory()->subscriptionParent()->create(['status' => 'completed', 'remaining_days' => 0]);

        $id = $this->asAdmin()->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->subscription())->assertCreated()->json('id');

        $this->assertSame(['pending', 'pending'], $this->statuses($id));
    }

    public function test_it_is_not_counted_as_pending(): void
    {
        $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));

        $this->asAdmin()->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('pending_bookings', 0);
    }

    public function test_the_client_accepts(): void
    {
        $id = $this->book($this->subscription());

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")->assertOk()->assertJsonPath('status', 'pending');

        $this->assertSame(['pending', 'pending'], $this->statuses($id));
        $this->assertSame(1, $this->sentToDrivers);
        $this->assertStringContainsString($id, $this->asDriver()->getJson('/api/v1/driver/bookings/available')->getContent());
        $this->assertSame(1, DB::table('activity_log')->where('event', 'booking.client_accepted')->count());
    }

    public function test_accepting_twice_is_refused(): void
    {
        $id = $this->book($this->body());
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")->assertOk();

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")
            ->assertStatus(409)->assertJsonPath('code', 'BOOKING_NOT_AWAITING_CLIENT');
        $this->assertSame(1, $this->sentToDrivers);
    }

    /** Le départ est une heure du Bénin : à 07:30 UTC, celui de 08:00 est passé. */
    public function test_a_past_departure_is_refused(): void
    {
        $id = $this->book($this->body(['pickup_time' => '08:00']));

        $this->travelTo('2027-01-04 07:30:00');
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")
            ->assertStatus(409)->assertJsonPath('code', 'BOOKING_DATE_PASSED');

        $this->travelTo('2027-01-04 06:30:00');
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")->assertOk();
    }

    public function test_the_return_ride_alone_cannot_be_accepted(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));
        $return = Booking::where('parent_booking_id', $id)->value('id');

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$return}/client-accepted")->assertStatus(409);
        $this->assertSame(['awaiting_client', 'awaiting_client'], $this->statuses($id));
    }

    public function test_accepting_needs_edit_bookings(): void
    {
        $id = $this->book($this->body());

        $this->asAdmin(['view-bookings', 'create-bookings'])->postJson("/api/v1/admin/bookings/{$id}/client-accepted")->assertForbidden();
    }

    public function test_cancelling_cancels_the_return_too(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'cancelled'])->assertOk();

        $this->assertSame(['cancelled', 'cancelled'], $this->statuses($id));
    }

    public function test_an_unanswered_subscription_expires_without_makeup(): void
    {
        $id = $this->book($this->subscription());

        $this->travelTo('2027-01-05 10:30:00');
        app(ExpireStaleBookings::class)();

        $this->assertSame(['expired', 'expired'], $this->statuses($id));
        $this->assertSame(0, Booking::find($id)->makeup_return_count);
    }

    public function test_deleting_removes_the_return_never_taken(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'cancelled'])->assertOk();
        $this->asAdmin()->deleteJson("/api/v1/admin/bookings/{$id}")->assertNoContent();
        $this->assertSame([], $this->statuses($id));

        $driven = Booking::factory()->create(['status' => 'cancelled']);
        $return = Booking::factory()->returnOf($driven)->completed($this->driver)->create();
        $this->asAdmin()->deleteJson("/api/v1/admin/bookings/{$driven->id}")->assertNoContent();
        $this->assertNotNull($return->fresh());
    }

    /** L'aller part à 07:00, le retour à 17:00 : une seule demande, qui expire d'un seul coup. */
    public function test_the_return_expires_with_the_outbound_ride(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));

        $this->travelTo('2027-01-05 10:30:00');
        $this->assertSame(2, app(ExpireStaleBookings::class)());

        $this->assertSame(['expired', 'expired'], $this->statuses($id));
        $this->assertSame(0, app(ExpireStaleBookings::class)());
    }

    public function test_deleting_removes_a_return_still_waiting(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));
        Booking::whereKey($id)->update(['status' => 'expired']);

        $this->asAdmin()->deleteJson("/api/v1/admin/bookings/{$id}")->assertNoContent();

        $this->assertSame([], $this->statuses($id));
    }

    /** Lue avant qu'un autre écran l'annule, la réservation ne se modifie plus. */
    public function test_a_booking_changed_meanwhile_is_not_edited(): void
    {
        $booking = Booking::findOrFail($this->book($this->body()));
        Booking::whereKey($booking->id)->update(['status' => 'cancelled']);

        try {
            app(UpdateAdminBooking::class)($booking, UpdateAdminBookingData::from($this->body(['base_price' => 9000])));
            $this->fail('La modification aurait dû être refusée.');
        } catch (ApiException $e) {
            $this->assertStringContainsString('en attente', $e->getMessage());
        }
        $this->assertEquals(1500, $booking->fresh()->base_price);
    }

    /** Le client accepte pendant qu'un autre écran annule : on ne laisse pas un retour seul aux agents. */
    public function test_cancelling_a_booking_changed_meanwhile_is_refused(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00']));
        $seen = Booking::findOrFail($id);
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$id}/client-accepted")->assertOk();

        try {
            app(ChangeBookingStatus::class)($seen, 'cancelled');
            $this->fail("L'annulation aurait dû être refusée.");
        } catch (ApiException $e) {
            $this->assertStringContainsString('vient de changer', $e->getMessage());
        }
        $this->assertSame(['pending', 'pending'], $this->statuses($id));
    }

    /** L'appel à la carte peut durer : il ne doit pas bloquer l'agent qui accepte. */
    public function test_the_route_is_measured_before_locking(): void
    {
        $booking = Booking::findOrFail($this->book($this->body()));
        $outside = DB::transactionLevel();
        $levels = [];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function () use (&$levels) {
            $levels[] = DB::transactionLevel();

            return Http::response(['routes' => [['summary' => ['distance' => 20_000]]]]);
        });

        app(UpdateAdminBooking::class)($booking, UpdateAdminBookingData::from($this->body(['to_lng' => 2.41])));

        $this->assertSame([$outside], $levels);
        $this->assertEquals(20, $booking->fresh()->distance);
    }

    public function test_empty_values_take_their_default(): void
    {
        $empty = ['awaiting_client' => null, 'days' => null, 'round_trip' => null];
        $id = $this->book($this->body($empty));
        $this->assertSame(['pending'], $this->statuses($id));

        $this->asAdmin()->putJson("/api/v1/admin/bookings/{$id}", $this->body($empty))->assertOk()->assertJsonPath('days', 1);
    }

    public function test_the_instructions_can_be_removed(): void
    {
        $id = $this->book($this->body(['round_trip' => true, 'return_time' => '17:00', 'special_requests' => 'Sonner deux fois']));

        $this->asAdmin()->putJson("/api/v1/admin/bookings/{$id}", $this->body(['round_trip' => true, 'return_time' => '17:00', 'special_requests' => null]))->assertOk();

        $this->assertSame([null, null], Booking::whereKey($id)->orWhere('parent_booking_id', $id)->pluck('special_requests')->all());
    }

    /** Tout abonnement a son dossier d'inscription, même né d'une course simple. */
    public function test_a_single_ride_turned_into_a_subscription_gets_its_enrollment(): void
    {
        $id = $this->book($this->body());
        $this->assertNull(Booking::findOrFail($id)->enrollment);

        $this->asAdmin()->putJson("/api/v1/admin/bookings/{$id}", $this->subscription())->assertOk();
        $token = Booking::findOrFail($id)->enrollment?->token;
        $this->assertNotNull($token);

        $this->asAdmin()->putJson("/api/v1/admin/bookings/{$id}", $this->subscription(['days' => 10]))->assertOk();
        $this->assertSame($token, Booking::findOrFail($id)->enrollment->token);
    }
}
