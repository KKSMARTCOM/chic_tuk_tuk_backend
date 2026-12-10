<?php

namespace Tests\Feature\Workforce;

use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 32 routes de Workforce ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/workforce-responses`,
 * statut compris. Horloge fixée au jeudi 2026-12-10 ; toutes les valeurs qu'une fabrique
 * tirerait au hasard (noms, téléphones, permis) sont posées à la main.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class WorkforceResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'workforce-responses';

    private string $adminToken;

    private string $koffiToken;

    private string $orphanToken;

    private string $bellaToken;

    private User $paul;

    private Driver $koffi;

    private Driver $bella;

    private Driver $carl;

    private Driver $dina;

    private Driver $emma;

    private DriverContract $koffiContract;

    private DriverContract $bellaContract;

    private DriverContract $emmaContract;

    private Vehicle $free;

    private LeaveRequest $firstRequest;

    private LeaveRequest $secondRequest;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 08:00:00');
        $draw = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$draw): string {
            $draw++;

            return substr(str_repeat(strtoupper(base_convert((string) (1_000_000 + $draw), 10, 36)), 64), 0, $length);
        });
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();
        Queue::fake();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());

        $admin = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $admin->assignRole('admin');
        $this->adminToken = $this->login('awa@chictuktuk.com');

        $this->paul = $this->account(Profil::Owner, 'Paul Proprio', 'paul@chictuktuk.com', '+22990000002');
        $this->paul->assignRole('proprietaire');

        // Koffi : sous contrat effectif depuis le 2026-06-01, une pause terminée (qui verrouille
        // son contrat) et deux demandes en attente.
        $this->travel(1)->minutes();
        $driven = $this->vehicle('T-0001');
        $drivenContract = $this->contract($driven, ['start_date' => '2026-06-01']);
        $this->koffi = $this->driver('Koffi Agent', 'koffi@chictuktuk.com', '+22990000003', 'P-000001', 'AG-001');
        $this->koffiToken = $this->login('koffi@chictuktuk.com');
        $this->koffiContract = DriverContract::factory()->forVehicleContract($drivenContract)->create([
            'driver_id' => $this->koffi->id, 'start_date' => '2026-06-01', 'start_confirmed_at' => '2026-06-01 08:00:00',
        ]);
        LeaveRequest::factory()->create([
            'driver_id' => $this->koffi->id, 'driver_contract_id' => $this->koffiContract->id,
            'start_date' => '2026-09-07', 'end_date' => '2026-09-11', 'requested_days' => 5, 'effective_days' => 5,
        ]);
        $this->travel(1)->minutes();
        $this->firstRequest = LeaveRequest::factory()->pending()->create([
            'driver_id' => $this->koffi->id, 'driver_contract_id' => $this->koffiContract->id,
            'start_date' => '2026-12-21', 'requested_days' => 2,
        ]);
        $this->travel(1)->minutes();
        $this->secondRequest = LeaveRequest::factory()->pending()->create([
            'driver_id' => $this->koffi->id, 'driver_contract_id' => $this->koffiContract->id,
            'start_date' => '2027-01-04', 'requested_days' => 3,
        ]);

        // Bella : contrat PROVISOIRE sur un véhicule en préparation, début prévu le 2026-12-15.
        $this->travel(1)->minutes();
        $preparing = $this->vehicle('T-0002');
        $pendingContract = $this->contract($preparing, ['status' => 'pending', 'start_date' => null]);
        $this->bella = $this->driver('Bella Provisoire', 'bella@chictuktuk.com', '+22990000004', 'P-000002', 'AG-002');
        $this->bellaToken = $this->login('bella@chictuktuk.com');
        $this->bellaContract = DriverContract::factory()->forVehicleContract($pendingContract)->provisional()->create([
            'driver_id' => $this->bella->id, 'start_date' => '2026-12-15',
        ]);

        // Carl : ancien agent, contrat terminé le 2026-11-30, une pause terminée.
        $this->travel(1)->minutes();
        $left = $this->vehicle('T-0003');
        $leftContract = $this->contract($left, ['start_date' => '2026-03-02']);
        $this->carl = $this->driver('Carl Ancien', 'carl@chictuktuk.com', '+22990000005', 'P-000003', 'AG-003');
        $carlContract = DriverContract::factory()->forVehicleContract($leftContract)->create([
            'driver_id' => $this->carl->id, 'start_date' => '2026-03-02', 'start_confirmed_at' => '2026-03-02 08:00:00',
            'status' => 'terminated', 'end_date' => '2026-11-30', 'end_reason' => 'demission',
        ]);
        LeaveRequest::factory()->create([
            'driver_id' => $this->carl->id, 'driver_contract_id' => $carlContract->id,
            'start_date' => '2026-05-04', 'end_date' => '2026-05-05', 'requested_days' => 2, 'effective_days' => 2,
        ]);
        $this->carl->update(['is_available' => false]);

        // Dina : sans contrat. Emma : contrat provisoire sur un autre véhicule, sans historique.
        $this->travel(1)->minutes();
        $this->dina = $this->driver('Dina Libre', 'dina@chictuktuk.com', '+22990000006', 'P-000004', null);
        $this->travel(1)->minutes();
        $spare = $this->vehicle('T-0004');
        $spareContract = $this->contract($spare, ['start_date' => '2026-11-02']);
        $this->emma = $this->driver('Emma Essai', 'emma@chictuktuk.com', '+22990000007', 'P-000005', null);
        $this->emmaContract = DriverContract::factory()->forVehicleContract($spareContract)->provisional()->create([
            'driver_id' => $this->emma->id, 'start_date' => '2026-12-14',
        ]);

        // Un véhicule libre sous contrat, et un compte agent sans fiche agent.
        $this->travel(1)->minutes();
        $this->free = $this->vehicle('T-0005');
        $this->contract($this->free, ['start_date' => '2026-12-01']);
        $orphan = $this->account(Profil::Driver, 'Olga Sans Fiche', 'olga@chictuktuk.com', '+22990000008');
        $orphan->assignRole('driver');
        $this->orphanToken = $this->login('olga@chictuktuk.com');
        $this->travel(1)->minutes();
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        parent::tearDown();
    }

    public function test_agents(): void
    {
        $base = '/api/v1/admin/drivers';

        $this->snapshot(self::DIR, 'drivers-index', $this->admin()->getJson($base));
        $this->snapshot(self::DIR, 'drivers-index-available', $this->admin()->getJson("{$base}?filter[is_available]=1&sort=name"));
        $this->snapshot(self::DIR, 'drivers-index-page-2', $this->admin()->getJson("{$base}?page=2&per_page=1"));
        $this->snapshot(self::DIR, 'drivers-show-effective', $this->admin()->getJson("{$base}/{$this->koffi->id}"));
        $this->snapshot(self::DIR, 'drivers-show-provisional', $this->admin()->getJson("{$base}/{$this->bella->id}"));
        $this->snapshot(self::DIR, 'drivers-show-former', $this->admin()->getJson("{$base}/{$this->carl->id}"));
        $this->snapshot(self::DIR, 'drivers-owners-for-new-contract', $this->admin()->getJson("{$base}/owners-for-new-contract"));
        $this->snapshot(self::DIR, 'drivers-owners-for-renewal', $this->admin()->getJson("{$base}/owners-for-renewal"));

        $store = $this->admin()->postJson($base, [
            'name' => 'Nouvel Agent', 'email' => 'nouvel@chictuktuk.com', 'phone' => '+22990000009',
            'password' => 'MotDePasse2026!', 'adresse' => 'Porto-Novo', 'license_number' => 'P-000009',
            'agent_code' => 'AG-009', 'agent_id' => 'ID-009', 'contract_mode' => 'new',
            'owner_id' => null, 'vehicle_id' => null, 'contract_months' => null, 'start_date' => null,
        ]);
        $this->snapshot(self::DIR, 'drivers-store', $store);

        $update = [
            'name' => 'Dina Corrigée', 'email' => 'dina@chictuktuk.com', 'phone' => '+22990000006',
            'adresse' => 'Ouidah', 'license_number' => 'P-000004', 'agent_code' => null, 'agent_id' => null,
            'owner_mode' => 'none', 'owner_id' => null, 'vehicle_id' => null,
            'existing_contract_months' => null, 'existing_start_date' => null,
            'renewal_agent_code' => null, 'renewal_agent_id' => null, 'renewal_owner_id' => null,
            'renewal_vehicle_id' => null, 'renewal_contract_months' => null, 'renewal_start_date' => null,
        ];
        $this->snapshot(self::DIR, 'drivers-update-put', $this->admin()->putJson("{$base}/{$this->dina->id}", $update));
        $this->snapshot(self::DIR, 'drivers-update-patch', $this->admin()->patchJson("{$base}/{$this->dina->id}", [...$update, 'adresse' => 'Abomey']));
        $this->snapshot(self::DIR, 'drivers-toggle-status', $this->admin()->postJson("{$base}/{$this->dina->id}/toggle-status", ['is_active' => false]));
        $this->snapshot(self::DIR, 'drivers-password', $this->admin()->postJson("{$base}/{$this->dina->id}/password", [
            'password' => 'Nouveau2026!', 'password_confirmation' => 'Nouveau2026!',
        ]));
        $this->admin()->deleteJson("{$base}/{$store->json('id')}")->assertNoContent();
    }

    public function test_contrats(): void
    {
        $base = '/api/v1/admin/driver-contracts';

        $this->snapshot(self::DIR, 'contracts-index', $this->admin()->getJson($base));
        $this->snapshot(self::DIR, 'contracts-index-sorted', $this->admin()->getJson("{$base}?sort=start_date&per_page=2"));
        $this->snapshot(self::DIR, 'contracts-assignable-vehicles', $this->admin()->getJson("{$base}/assignable-vehicles"));
        $this->snapshot(self::DIR, 'contracts-show-effective', $this->admin()->getJson("{$base}/{$this->koffiContract->id}"));
        $this->snapshot(self::DIR, 'contracts-show-provisional', $this->admin()->getJson("{$base}/{$this->bellaContract->id}"));

        $this->snapshot(self::DIR, 'contracts-update', $this->admin()->putJson("{$base}/{$this->bellaContract->id}", [
            'start_date' => '2026-12-16', 'contract_months' => 30, 'vehicle_id' => null,
        ]));
        $this->snapshot(self::DIR, 'contracts-postpone-start', $this->admin()->postJson("{$base}/{$this->bellaContract->id}/postpone-start", ['start_date' => '2026-12-17']));
        $this->snapshot(self::DIR, 'contracts-confirm-start', $this->admin()->postJson("{$base}/{$this->bellaContract->id}/confirm-start", ['start_date' => '2026-12-10']));
        $this->snapshot(self::DIR, 'contracts-end', $this->admin()->postJson("{$base}/{$this->koffiContract->id}/end", [
            'end_date' => '2026-12-09', 'end_reason' => 'demission', 'end_notes' => 'Départ annoncé',
        ]));
        $this->snapshot(self::DIR, 'contracts-reopen', $this->admin()->postJson("{$base}/{$this->koffiContract->id}/reopen"));
        $this->admin()->deleteJson("{$base}/{$this->emmaContract->id}")->assertNoContent();
    }

    public function test_pauses_admin(): void
    {
        $this->snapshot(self::DIR, 'leaves-index', $this->admin()->getJson('/api/v1/admin/leaves'));
        $this->snapshot(self::DIR, 'leaves-index-sorted', $this->admin()->getJson('/api/v1/admin/leaves?sort=-leave_days_used'));
        $this->snapshot(self::DIR, 'leaves-index-page-2', $this->admin()->getJson('/api/v1/admin/leaves?sort=name&page=2&per_page=1'));
        $this->snapshot(self::DIR, 'leaves-show', $this->admin()->getJson("/api/v1/admin/leaves/{$this->koffi->id}"));
        $this->snapshot(self::DIR, 'leaves-requests', $this->admin()->getJson('/api/v1/admin/leave-requests'));

        $ongoing = $this->admin()->postJson("/api/v1/admin/drivers/{$this->koffi->id}/leaves/ongoing", ['start_date' => '2026-12-08', 'requested_days' => 3]);
        $this->snapshot(self::DIR, 'leaves-store-ongoing', $ongoing);
        $this->snapshot(self::DIR, 'leaves-update-ongoing', $this->admin()->patchJson("/api/v1/admin/leaves/{$ongoing->json('id')}/ongoing", ['start_date' => '2026-12-09', 'requested_days' => 2]));
        $this->snapshot(self::DIR, 'leaves-end', $this->admin()->patchJson("/api/v1/admin/leaves/{$ongoing->json('id')}/end", ['end_date' => '2026-12-10']));

        // Après la pause en cours, terminée : valider la demande en ouvre une autre.
        $this->snapshot(self::DIR, 'leaves-approve', $this->admin()->postJson("/api/v1/admin/leave-requests/{$this->firstRequest->id}/approve"));
        $this->snapshot(self::DIR, 'leaves-reject', $this->admin()->postJson("/api/v1/admin/leave-requests/{$this->secondRequest->id}/reject", [
            'rejection_reason' => 'Période trop chargée',
        ]));

        $historical = $this->admin()->postJson("/api/v1/admin/drivers/{$this->koffi->id}/leaves/historical", ['start_date' => '2026-10-05', 'requested_days' => 2]);
        $this->snapshot(self::DIR, 'leaves-store-historical', $historical);
        $this->snapshot(self::DIR, 'leaves-update-historical', $this->admin()->patchJson("/api/v1/admin/leaves/{$historical->json('id')}/historical", ['start_date' => '2026-10-12', 'requested_days' => 3]));
        $this->admin()->deleteJson("/api/v1/admin/leaves/{$historical->json('id')}")->assertNoContent();
    }

    public function test_pauses_agent(): void
    {
        $this->snapshot(self::DIR, 'driver-leaves-index', $this->as($this->koffiToken)->getJson('/api/v1/driver/leaves'));
        $request = ['start_date' => '2027-02-01', 'requested_days' => 2];
        $this->snapshot(self::DIR, 'refus-leave-already-pending', $this->as($this->koffiToken)->postJson('/api/v1/driver/leaves', $request));

        LeaveRequest::query()->where('status', 'pending')->delete();
        $this->snapshot(self::DIR, 'driver-leaves-store', $this->as($this->koffiToken)->postJson('/api/v1/driver/leaves', $request));
    }

    public function test_refus(): void
    {
        $this->snapshot(self::DIR, 'refus-driver-profile-missing-index', $this->as($this->orphanToken)->getJson('/api/v1/driver/leaves'));
        $this->snapshot(self::DIR, 'refus-driver-profile-missing-store', $this->as($this->orphanToken)->postJson('/api/v1/driver/leaves', [
            'start_date' => '2027-02-01', 'requested_days' => 2,
        ]));
        $this->snapshot(self::DIR, 'refus-leave-contract-not-started', $this->as($this->bellaToken)->postJson('/api/v1/driver/leaves', [
            'start_date' => '2027-02-01', 'requested_days' => 2,
        ]));
        $this->snapshot(self::DIR, 'refus-end-not-started', $this->admin()->postJson("/api/v1/admin/driver-contracts/{$this->bellaContract->id}/end", [
            'end_date' => '2026-12-10', 'end_reason' => 'demission',
        ]));
        $this->snapshot(self::DIR, 'refus-delete-active', $this->admin()->deleteJson("/api/v1/admin/driver-contracts/{$this->koffiContract->id}"));
        $this->snapshot(self::DIR, 'refus-update-locked', $this->admin()->putJson("/api/v1/admin/driver-contracts/{$this->koffiContract->id}", [
            'start_date' => '2026-06-01', 'contract_months' => 30, 'vehicle_id' => null,
        ]));
        $this->snapshot(self::DIR, 'refus-drivers-sort', $this->admin()->getJson('/api/v1/admin/drivers?sort=inconnu'));
        $this->snapshot(self::DIR, 'refus-leaves-sort', $this->admin()->getJson('/api/v1/admin/leaves?sort=inconnu'));
    }

    // ----- Données -----------------------------------------------------------

    private function account(Profil $profil, string $name, string $email, string $phone): User
    {
        return User::factory()->profil($profil)->create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'adresse' => 'Cotonou',
            'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
    }

    private function driver(string $name, string $email, string $phone, string $license, ?string $agentCode): Driver
    {
        $user = $this->account(Profil::Driver, $name, $email, $phone);
        $user->assignRole('driver');

        return Driver::factory()->create(['user_id' => $user->id, 'license_number' => $license, 'agent_code' => $agentCode]);
    }

    private function vehicle(string $number): Vehicle
    {
        return Vehicle::factory()->create(['owner_id' => $this->paul->id, 'vehicle_number' => $number]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function contract(Vehicle $vehicle, array $overrides): VehicleContract
    {
        return VehicleContract::factory()->forVehicle($vehicle)->create($overrides);
    }

    /** Voir NotificationsApiTest : le garde mémorise l'utilisateur entre deux requêtes. */
    private function admin(): static
    {
        return $this->as($this->adminToken);
    }

    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
