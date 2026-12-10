<?php

namespace Tests\Feature\Fleet;

use App\Domains\Fleet\Application\Notifications\FleetNotifications;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Qui est prévenu des véhicules, depuis le domaine Fleet (2026-12). */
class FleetNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_pause_de_vehicule_previent_son_proprietaire_seul(): void
    {
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        User::factory()->profil(Profil::Admin)->create()->assignRole('admin');
        $owner = User::factory()->profil(Profil::Owner)->create();
        $contract = VehicleContract::factory()->forVehicle(Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => 'T-0042']))->create();
        $pause = VehiclePause::factory()->forContract($contract)->ongoing()->create(['start_date' => '2026-12-07', 'reason_type' => 'technical']);

        app(FleetNotifications::class)->vehiclePaused($pause);

        $notification = Notification::query()->sole();
        $this->assertSame($owner->id, $notification->user_id);
        $this->assertSame('Véhicule en pause', $notification->title);
    }

    /** Appelée depuis Workforce : un appelant oublié ferait taire le propriétaire. */
    public function test_la_fin_d_un_contrat_agent_previent_toujours_le_proprietaire(): void
    {
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        $admin = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('Bon-mot-de-passe1!')]);
        $admin->assignRole('admin');
        $contract = DriverContract::factory()->forVehicleContract(VehicleContract::factory()->create())->create([
            'start_date' => now()->subMonths(3)->toDateString(),
        ]);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
        Auth::forgetGuards();

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/admin/driver-contracts/{$contract->id}/end", [
                'end_date' => now()->subDays(2)->toDateString(), 'end_reason' => 'demission',
            ])
            ->assertOk();

        $this->assertSame('Véhicule immobilisé', Notification::where('user_id', $contract->vehicle->owner_id)->sole()->title);
    }
}
