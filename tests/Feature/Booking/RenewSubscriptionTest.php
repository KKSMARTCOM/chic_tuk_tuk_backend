<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\CreateBooking;
use App\Domains\Booking\Application\Actions\RenewSubscription;
use App\Domains\Booking\Application\Data\AdminBookingDetailData;
use App\Domains\Booking\Application\Data\CreateAdminBookingData;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollmentPerson;
use App\Domains\Booking\Domain\Rules\BookingLifecycle;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Application\PushSender;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Le renouvellement d'un abonnement achevé depuis l'administration (2026-12-18) : qui peut l'être,
 * ce que la reconduction reprend, et la route.
 */
class RenewSubscriptionTest extends TestCase
{
    use BuildsSubscriptions;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(PushSender::class)->shouldIgnoreMissing();
        Http::fake([
            'api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]], 200),
        ]);
    }

    /** Le corps du formulaire : 10 journées du lundi au vendredi, à partir du lundi 5 octobre 2026. */
    private function body(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Awa Dossou', 'phone' => '+22997000000',
            'from_location' => 'Cadjehoun', 'to_location' => 'Fidjrosse',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => '2026-10-05', 'pickup_time' => '07:00', 'base_price' => 1500,
            'days' => 10, 'circulation_days' => [1, 2, 3, 4, 5],
        ], $extra);
    }

    private function renew(Booking $source, array $extra = []): Booking
    {
        return app(RenewSubscription::class)($source, CreateAdminBookingData::validateAndCreate($this->body($extra)));
    }

    /** L'inscription remplie de la source, avec deux enfants et une pièce sur le disque. */
    private function submittedEnrollment(Booking $source): SubscriptionEnrollment
    {
        Storage::disk('local')->put('enrollments/source/piece.jpg', 'image');
        $enrollment = SubscriptionEnrollment::create([
            'booking_id' => $source->id, 'token' => SubscriptionEnrollment::newToken(), 'token_expires_at' => now()->addDays(30),
            'client_name' => 'Awa Dossou', 'whatsapp' => '+22997000000', 'home_address' => 'Cadjehoun',
            'kind' => 'school', 'school_name' => 'Collège Père Aupiais', 'commitments_accepted_at' => now(),
            'id_document_type' => 'cni', 'id_document_path' => 'enrollments/source/piece.jpg', 'id_document_uploaded_at' => now(),
            'submitted_at' => now()->subMonth(),
        ]);
        foreach ([1, 2] as $position) {
            SubscriptionEnrollmentPerson::create([
                'enrollment_id' => $enrollment->id, 'position' => $position, 'full_name' => "Enfant {$position}", 'age' => 9, 'school_class' => 'CM1',
            ]);
        }

        return $enrollment;
    }

    /** Un abonnement de 3 jours dont les trois journées sont faites. */
    private function finished(array $overrides = []): Booking
    {
        $driver = $this->makeDriver();
        $parent = $this->makeParent(array_merge([
            'status' => 'completed', 'remaining_days' => 1, 'next_recurring_date' => null,
            'driver_id' => $driver->id, 'subscription_driver_id' => $driver->id,
        ], $overrides));
        $this->makeChild($parent, ['status' => 'completed', 'pickup_date' => '2026-09-29']);
        $this->makeChild($parent, ['status' => 'completed', 'pickup_date' => '2026-09-30']);

        return $parent->refresh();
    }

    public function test_a_finished_subscription_is_renewable(): void
    {
        $this->assertTrue(BookingLifecycle::canRenewSubscription($this->finished()));
    }

    public function test_a_terminated_subscription_is_renewable(): void
    {
        $parent = $this->finished(['remaining_days' => 0, 'subscription_terminated_at' => now()]);

        $this->assertTrue(BookingLifecycle::canRenewSubscription($parent));
    }

    public function test_a_missed_first_day_still_allows_renewal(): void
    {
        $this->assertTrue(BookingLifecycle::canRenewSubscription($this->finished(['status' => 'missed'])));
    }

    public function test_a_running_subscription_is_not_renewable(): void
    {
        $this->assertFalse(BookingLifecycle::canRenewSubscription($this->finished(['remaining_days' => 5])));
    }

    public function test_a_pending_child_blocks_renewal(): void
    {
        $parent = $this->finished();
        $this->makeChild($parent, ['status' => 'pending', 'pickup_date' => '2026-10-01']);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($parent->refresh()));
    }

    public function test_a_cancelled_parent_is_not_renewable(): void
    {
        $this->assertFalse(BookingLifecycle::canRenewSubscription($this->finished(['status' => 'cancelled'])));
    }

    public function test_a_single_ride_is_not_renewable(): void
    {
        $ride = $this->makeParent(['status' => 'completed', 'is_recurring' => false, 'days' => 1, 'remaining_days' => 0, 'week_days' => null]);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($ride));
    }

    public function test_an_already_renewed_subscription_is_not_renewable(): void
    {
        $parent = $this->finished();
        $this->makeParent(['renewed_from_id' => $parent->id]);

        $this->assertFalse(BookingLifecycle::canRenewSubscription($parent->refresh()));
        $this->assertSame($parent->id, $parent->renewal->renewedFrom->id);
    }

    // ----- L'action ------------------------------------------------------------

    public function test_renewal_creates_a_linked_subscription(): void
    {
        $source = $this->finished();

        $renewed = $this->renew($source);

        $this->assertTrue($renewed->is_recurring);
        $this->assertSame($source->id, $renewed->renewed_from_id);
        $this->assertSame(10, $renewed->days);
        $this->assertSame([1, 2, 3, 4, 5], $renewed->circulation_days);
        $this->assertFalse(BookingLifecycle::canRenewSubscription($source->refresh()));
    }

    public function test_renewal_assigns_the_holder(): void
    {
        $source = $this->finished();

        $renewed = $this->renew($source);

        $this->assertSame($source->subscription_driver_id, $renewed->driver_id);
        $this->assertSame($source->subscription_driver_id, $renewed->subscription_driver_id);
        $this->assertSame('confirmed', $renewed->status);
    }

    public function test_renewal_without_an_assignable_holder_stays_without_driver(): void
    {
        $source = $this->finished();
        $source->subscriptionDriver->user->update(['is_active' => false]);

        $renewed = $this->renew($source);

        $this->assertNull($renewed->driver_id);
        $this->assertSame('pending', $renewed->status);
        $this->assertSame($source->id, $renewed->renewed_from_id);
    }

    public function test_renewal_copies_a_submitted_enrollment(): void
    {
        Storage::fake('local');
        $source = $this->finished();
        $this->submittedEnrollment($source);

        $copy = $this->renew($source)->enrollment;

        $this->assertNotNull($copy->submitted_at);
        $this->assertSame('Collège Père Aupiais', $copy->school_name);
        $this->assertSame(['Enfant 1', 'Enfant 2'], $copy->people->pluck('full_name')->all());
        $this->assertNotSame('enrollments/source/piece.jpg', $copy->id_document_path);
        Storage::disk('local')->assertExists($copy->id_document_path);
        Storage::disk('local')->assertExists('enrollments/source/piece.jpg');
    }

    public function test_renewal_without_the_id_document_copies_the_answers(): void
    {
        Storage::fake('local');
        $source = $this->finished();
        $this->submittedEnrollment($source)->update(['id_document_path' => null, 'id_document_purged_at' => now()]);

        $copy = $this->renew($source)->enrollment;

        $this->assertNotNull($copy->submitted_at);
        $this->assertSame('Awa Dossou', $copy->client_name);
        $this->assertNull($copy->id_document_path);
        $this->assertNull($copy->id_document_purged_at);
    }

    public function test_renewal_of_an_unsubmitted_enrollment_leaves_it_empty(): void
    {
        $source = $this->finished();
        SubscriptionEnrollment::create(['booking_id' => $source->id, 'token' => SubscriptionEnrollment::newToken(), 'token_expires_at' => now()->addDays(30)]);

        $copy = $this->renew($source)->enrollment;

        $this->assertNull($copy->submitted_at);
        $this->assertNull($copy->client_name);
    }

    public function test_a_second_renewal_is_refused(): void
    {
        $source = $this->finished();
        $this->renew($source);

        try {
            $this->renew($source->refresh());
            $this->fail('Le second renouvellement aurait dû être refusé.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame('BOOKING_NOT_RENEWABLE', $e->errorCode);
        }
        $this->assertSame(1, Booking::where('renewed_from_id', $source->id)->count());
    }

    // ----- La route ------------------------------------------------------------

    private function asAdmin(array $permissions = ['view-bookings', 'create-bookings', 'edit-bookings', 'delete-bookings']): self
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_the_route_renews_and_links_both_subscriptions(): void
    {
        $source = $this->finished();

        $response = $this->asAdmin()->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body())
            ->assertCreated()
            ->assertJsonPath('renewed_from_id', $source->id)
            ->assertJsonPath('renewed_from_number', $source->booking_number)
            ->assertJsonPath('can_renew', false);

        $this->asAdmin()->getJson("/api/v1/admin/bookings/{$source->id}")
            ->assertOk()
            ->assertJsonPath('can_renew', false)
            ->assertJsonPath('renewal_id', $response->json('id'))
            ->assertJsonPath('renewal_number', $response->json('booking_number'));

        $this->assertDatabaseHas('activity_log', ['event' => 'booking.renewed', 'subject_id' => $response->json('id')]);
    }

    public function test_the_detail_says_a_finished_subscription_is_renewable(): void
    {
        $source = $this->finished();

        $this->asAdmin()->getJson("/api/v1/admin/bookings/{$source->id}")
            ->assertOk()
            ->assertJsonPath('can_renew', true)
            ->assertJsonPath('renewal_id', null)
            ->assertJsonPath('renewed_from_id', null);
    }

    public function test_the_route_needs_create_bookings(): void
    {
        $source = $this->finished();

        $this->asAdmin(['view-bookings', 'edit-bookings'])->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body())
            ->assertForbidden();
    }

    public function test_a_running_subscription_is_refused_by_the_route(): void
    {
        $source = $this->finished(['remaining_days' => 5]);

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body())
            ->assertStatus(409)
            ->assertJsonPath('code', 'BOOKING_NOT_RENEWABLE');
    }

    public function test_a_start_outside_the_circulation_days_is_refused(): void
    {
        $source = $this->finished();

        // Le samedi 3 octobre 2026, hors du lundi → vendredi.
        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body(['pickup_date' => '2026-10-03']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('pickup_date');
    }

    public function test_deleting_the_renewal_makes_the_subscription_renewable_again(): void
    {
        $source = $this->finished();
        $renewed = $this->renew($source);
        $renewed->update(['status' => 'cancelled']);

        $this->asAdmin()->deleteJson("/api/v1/admin/bookings/{$renewed->id}")->assertSuccessful();

        $this->asAdmin()->getJson("/api/v1/admin/bookings/{$source->id}")
            ->assertJsonPath('can_renew', true)
            ->assertJsonPath('renewal_number', null);
    }

    public function test_a_renewal_of_a_single_day_is_refused(): void
    {
        $source = $this->finished();

        $this->asAdmin()->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body(['days' => 1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('days');

        $this->assertSame(0, Booking::where('renewed_from_id', $source->id)->count());
    }

    // ----- Les finitions --------------------------------------------------------

    public function test_the_route_also_needs_edit_bookings(): void
    {
        $source = $this->finished();

        $this->asAdmin(['view-bookings', 'create-bookings'])->postJson("/api/v1/admin/bookings/{$source->id}/renew", $this->body())
            ->assertForbidden();
    }

    /** La distance mesurée avant la transaction est reprise telle quelle : aucun appel de plus. */
    public function test_a_measured_distance_is_not_measured_again(): void
    {
        Http::fake();

        $booking = app(CreateBooking::class)([...CreateAdminBookingData::validateAndCreate($this->body(['days' => 1, 'circulation_days' => null]))->toServicePayload(), 'distance' => 7.5]);

        Http::assertNothingSent();
        $this->assertEquals(7.5, (float) $booking->distance);
    }

    public function test_a_failed_renewal_leaves_no_copied_id_document(): void
    {
        Storage::fake('local');
        $source = $this->finished();
        $this->submittedEnrollment($source);
        SubscriptionEnrollmentPerson::creating(fn () => throw new \RuntimeException('panne'));

        try {
            $this->renew($source);
            $this->fail('Le renouvellement aurait dû échouer.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(['enrollments/source/piece.jpg'], Storage::disk('local')->allFiles('enrollments'));
        $this->assertSame(0, Booking::where('renewed_from_id', $source->id)->count());
    }

    /** Une course simple ne cherche ni renouvellement ni abonnement reconduit. */
    public function test_a_single_ride_detail_does_not_look_for_renewals(): void
    {
        $ride = $this->makeParent(['status' => 'completed', 'is_recurring' => false, 'days' => 1, 'remaining_days' => 0, 'week_days' => null]);

        DB::enableQueryLog();
        AdminBookingDetailData::fromModel($ride);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, 'renewed_from_id'));

        $this->assertCount(0, $queries, $queries->implode("\n"));
    }

    public function test_a_subscription_detail_asks_for_its_renewal_once(): void
    {
        $source = $this->finished();

        DB::enableQueryLog();
        AdminBookingDetailData::fromModel($source);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => str_contains($q, '"renewed_from_id"'));

        $this->assertCount(1, $queries, $queries->implode("\n"));
    }
}
