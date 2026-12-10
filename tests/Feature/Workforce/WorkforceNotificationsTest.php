<?php

namespace Tests\Feature\Workforce;

use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Application\Notifications\WorkforceNotifications;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Qui est prévenu des pauses et des débuts d'agent, depuis le domaine Workforce (2026-12). */
class WorkforceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $secondAdmin;

    private Driver $driver;

    private DriverContract $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('Bon-mot-de-passe1!')]);
        $this->admin->assignRole('admin');
        $this->secondAdmin = User::factory()->profil(Profil::Admin)->create();
        $this->secondAdmin->assignRole('admin');

        $agent = User::factory()->profil(Profil::Driver)->create(['password' => Hash::make('Bon-mot-de-passe1!')]);
        $agent->assignRole('driver');
        $this->driver = Driver::factory()->create(['user_id' => $agent->id]);
        $this->contract = DriverContract::factory()->forVehicleContract(VehicleContract::factory()->create())->create([
            'driver_id' => $this->driver->id, 'start_date' => now()->subMonths(3)->toDateString(),
        ]);
    }

    public function test_une_demande_de_pause_previent_les_administrateurs(): void
    {
        $this->as($this->driver->user)
            ->postJson('/api/v1/driver/leaves', ['start_date' => now()->addDays(7)->toDateString(), 'requested_days' => 2])
            ->assertCreated();

        $this->assertEqualsCanonicalizing(
            [$this->admin->id, $this->secondAdmin->id],
            Notification::query()->where('title', 'Nouvelle demande de pause')->pluck('user_id')->all(),
        );
        $this->assertSame(0, Notification::query()->where('user_id', $this->driver->user_id)->count());
    }

    public function test_une_pause_validee_previent_l_agent_et_aucun_administrateur(): void
    {
        $request = LeaveRequest::factory()->pending()->create([
            'driver_id' => $this->driver->id, 'driver_contract_id' => $this->contract->id, 'requested_days' => 2,
        ]);

        $this->as($this->admin)->postJson("/api/v1/admin/leave-requests/{$request->id}/approve")->assertOk();

        $this->assertSame('Votre pause est validée', Notification::query()->where('user_id', $this->driver->user_id)->sole()->title);
        // Le propriétaire est prévenu de la pause de son véhicule ; aucun administrateur ne l'est.
        $this->assertSame(0, Notification::query()->whereIn('user_id', [$this->admin->id, $this->secondAdmin->id])->count());
    }

    public function test_le_rappel_d_un_debut_depasse_previent_les_administrateurs(): void
    {
        $this->contract->update(['start_confirmed_at' => null, 'start_date' => now()->subDay()->toDateString()]);

        app(WorkforceNotifications::class)->provisionalStartOverdue($this->contract->refresh());

        $this->assertEqualsCanonicalizing(
            [$this->admin->id, $this->secondAdmin->id],
            Notification::query()->where('title', 'Début d\'agent à confirmer')->pluck('user_id')->all(),
        );
    }

    private function as(User $user): static
    {
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }
}
