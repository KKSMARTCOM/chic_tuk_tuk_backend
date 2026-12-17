<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * L'API accepte une liste de jours de circulation (`circulation_days`, 2026-12-17), et encore
 * l'ancien code `week_days` d'un écran pas encore mis à jour.
 */
class CirculationDaysInputTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.turnstile.secret' => null]);
        Http::fake([
            'api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]], 200),
        ]);
    }

    private function monday(): Carbon
    {
        return now()->addDays(2)->next(CarbonInterface::MONDAY);
    }

    private function publicBooking(array $extra = []): array
    {
        return array_merge([
            'from_location' => 'Cadjehoun', 'to_location' => 'Fidjrosse',
            'from_lat' => 6.36, 'from_lng' => 2.38, 'to_lat' => 6.37, 'to_lng' => 2.35,
            'pickup_date' => $this->monday()->toDateString(),
            'pickup_time' => '08:00',
            'phone' => '+22997000000',
            'terms_accepted' => true,
            'days' => 6,
        ], $extra);
    }

    private function adminToken(array $permissions): string
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        Auth::forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
    }

    private function adminPayload(array $extra = []): array
    {
        return array_merge([
            'client_name' => 'Awa Dossou',
            'phone' => '+22997000000',
            'from_location' => 'Cotonou', 'to_location' => 'Calavi',
            'from_lat' => 6.36, 'from_lng' => 2.42, 'to_lat' => 6.45, 'to_lng' => 2.35,
            'pickup_date' => $this->monday()->toDateString(),
            'pickup_time' => '08:00',
            'base_price' => 1000,
            'days' => 6,
        ], $extra);
    }

    private function latest(): Booking
    {
        return Booking::whereNull('parent_booking_id')->latest()->firstOrFail();
    }

    public function test_le_site_public_reserve_des_jours_a_la_carte(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking(['circulation_days' => [1, 2, 4, 5]]))->assertCreated();

        $booking = $this->latest();
        $this->assertSame([1, 2, 4, 5], $booking->circulation_days);
        $this->assertNull($booking->week_days);
        $this->assertSame($this->monday()->addDays(8)->toDateString(), $booking->subscription_end_date->toDateString());
    }

    public function test_l_ancien_code_marche_encore(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking(['week_days' => 'lun_ven']))->assertCreated();

        $this->assertSame([1, 2, 3, 4, 5], $this->latest()->circulation_days);
    }

    public function test_la_liste_l_emporte_sur_le_code(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking([
            'week_days' => 'lun_dim',
            'circulation_days' => [1, 4],
        ]))->assertCreated();

        $this->assertSame([1, 4], $this->latest()->circulation_days);
    }

    public function test_une_liste_vide_est_refusee(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking(['circulation_days' => []]))
            ->assertStatus(422)
            ->assertJsonPath('errors.circulation_days.0', 'Choisissez au moins un jour de circulation.');
    }

    public function test_un_abonnement_sans_jours_est_refuse(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking())
            ->assertStatus(422)
            ->assertJsonPath('errors.circulation_days.0', 'Les jours de circulation sont requis pour une réservation sur plusieurs jours.');
    }

    public function test_un_jour_hors_de_la_semaine_est_refuse(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking(['circulation_days' => [1, 7]]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['circulation_days.1']]);
    }

    public function test_un_booleen_n_est_pas_un_jour(): void
    {
        $token = $this->adminToken(['create-bookings']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/admin/bookings', $this->adminPayload(['circulation_days' => [true]]))
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['circulation_days.0']]);
    }

    public function test_un_depart_un_mercredi_nomme_les_jours(): void
    {
        $this->postJson('/api/v1/public/bookings', $this->publicBooking([
            'circulation_days' => [1, 2, 4, 5],
            'pickup_date' => $this->monday()->addDays(2)->toDateString(),
        ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.pickup_date.0', 'La date de départ ne tombe pas un jour de circulation : choisissez un lundi, mardi, jeudi ou vendredi.');
    }

    public function test_l_admin_cree_des_jours_a_la_carte(): void
    {
        $token = $this->adminToken(['create-bookings']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/admin/bookings', $this->adminPayload(['circulation_days' => [1, 2, 4, 5]]))
            ->assertCreated();

        $this->assertSame([1, 2, 4, 5], $this->latest()->circulation_days);
    }

    public function test_changer_les_jours_recalcule_la_fin(): void
    {
        $monday = $this->monday();
        $booking = $this->makeParent([
            'status' => 'pending',
            'pickup_date' => $monday->toDateString(),
            'days' => 6, 'remaining_days' => 6,
            'week_days' => null, 'circulation_days' => [1, 2, 3, 4, 5],
            'subscription_end_date' => $monday->copy()->addDays(7)->toDateString(),
        ]);
        $token = $this->adminToken(['edit-bookings']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/v1/admin/bookings/{$booking->id}", $this->adminPayload(['circulation_days' => [1, 2, 4, 5]]))
            ->assertOk();

        $this->assertSame($monday->copy()->addDays(8)->toDateString(), $booking->fresh()->subscription_end_date->toDateString());
        $this->assertSame([1, 2, 4, 5], $booking->fresh()->circulation_days);
    }

    public function test_la_meme_liste_dans_un_autre_ordre_ne_recalcule_rien(): void
    {
        $monday = $this->monday();
        $booking = $this->makeParent([
            'status' => 'pending',
            'pickup_date' => $monday->toDateString(),
            'days' => 6, 'remaining_days' => 6,
            'week_days' => null, 'circulation_days' => [1, 2, 4, 5],
            // Valeurs volontairement distinctes de celles que le calendrier recalculerait.
            'next_recurring_date' => '2030-01-01 01:00:00',
            'subscription_end_date' => '2030-01-31',
        ]);
        $token = $this->adminToken(['edit-bookings']);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->putJson("/api/v1/admin/bookings/{$booking->id}", $this->adminPayload(['circulation_days' => [5, 4, 2, 1]]))
            ->assertOk();

        $this->assertSame('2030-01-31', $booking->fresh()->subscription_end_date->toDateString());
        $this->assertSame('2030-01-01', $booking->fresh()->next_recurring_date->toDateString());
    }
}
