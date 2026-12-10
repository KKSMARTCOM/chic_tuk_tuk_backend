<?php

namespace Tests\Feature\Fleet;

use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 41 routes de Fleet ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/fleet-responses`,
 * statut compris. Les preuves (fichiers) sont vérifiées par leur statut et leurs en-têtes.
 * Horloge fixée au mardi 2026-12-08 ; toutes les valeurs qu'une fabrique tirerait au hasard
 * (noms, immatriculations, permis) sont posées à la main.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class FleetResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'fleet-responses';

    private string $adminToken;

    private string $ownerToken;

    private User $paul;

    private User $rita;

    private Vehicle $driven;

    private Vehicle $preparing;

    private Vehicle $settled;

    private Vehicle $ritaFree;

    private Vehicle $ritaAssigned;

    private Vehicle $unowned;

    private VehicleContract $activeContract;

    private VehicleContract $pendingContract;

    private VehicleContract $settledContract;

    private VehicleContract $assignedContract;

    private VehicleContractPreparationStep $doneStep;

    private InternalAssignment $assignment;

    private Driver $zoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 08:00:00');
        $draw = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$draw): string {
            $draw++;

            return substr(str_repeat(strtoupper(base_convert((string) (1_000_000 + $draw), 10, 36)), 64), 0, $length);
        });
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());

        $admin = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $admin->assignRole('admin');
        $this->adminToken = $this->login('awa@chictuktuk.com');

        $this->paul = $this->account(Profil::Owner, 'Paul Proprio', 'paul@chictuktuk.com', '+22990000002');
        $this->paul->assignRole('proprietaire');
        $this->ownerToken = $this->login('paul@chictuktuk.com');
        $this->travel(1)->minutes();
        $this->rita = $this->account(Profil::Owner, 'Rita Proprio', 'rita@chictuktuk.com', '+22990000003');
        $this->rita->assignRole('proprietaire');

        // Paul : un véhicule conduit, un en préparation, un soldé.
        $this->driven = $this->vehicle($this->paul, 'T-0001');
        $this->activeContract = $this->contract($this->driven, ['start_date' => '2026-10-01']);
        $koffi = $this->driver('Koffi Agent', 'koffi@chictuktuk.com', '+22990000004', 'P-000001');
        DriverContract::factory()->create([
            'driver_id' => $koffi->id, 'vehicle_id' => $this->driven->id,
            'vehicle_contract_id' => $this->activeContract->id, 'start_date' => '2026-10-01',
        ]);
        VehiclePause::factory()->forContract($this->activeContract)->create([
            'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'reason_notes' => 'Pneu',
        ]);
        VehiclePause::factory()->forContract($this->activeContract)->ongoing()->create([
            'start_date' => '2026-12-07', 'reason_type' => 'accident', 'reason_notes' => 'Choc léger',
        ]);

        $this->travel(1)->minutes();
        $this->preparing = $this->vehicle($this->paul, 'T-0002');
        $this->pendingContract = $this->contract($this->preparing, ['status' => 'pending', 'start_date' => null]);
        Storage::disk('local')->put("preparation/{$this->pendingContract->id}/wifi.pdf", '%PDF-1.4 wifi');
        $this->doneStep = VehicleContractPreparationStep::factory()->done('2026-12-01')->create([
            'vehicle_contract_id' => $this->pendingContract->id,
            'proof_path' => "preparation/{$this->pendingContract->id}/wifi.pdf",
            'proof_original_name' => 'wifi.pdf', 'proof_mime_type' => 'application/pdf', 'proof_size' => 13,
        ]);
        VehicleContractPreparationStep::factory()->agentArrival()->create(['vehicle_contract_id' => $this->pendingContract->id]);

        $this->travel(1)->minutes();
        $this->settled = $this->vehicle($this->paul, 'T-0003');
        $this->settledContract = $this->contract($this->settled, [
            'start_date' => '2026-06-01', 'status' => 'completed', 'end_date' => '2026-11-30',
        ]);

        // Rita : un véhicule libre, un sous contrat avec une affectation interne.
        $this->travel(1)->minutes();
        $this->ritaFree = $this->vehicle($this->rita, 'T-0004');
        $this->travel(1)->minutes();
        $this->ritaAssigned = $this->vehicle($this->rita, 'T-0006');
        $this->assignedContract = $this->contract($this->ritaAssigned, ['start_date' => '2026-11-02']);
        $this->zoe = $this->driver('zoé Interne', 'zoe@chictuktuk.com', '+22990000005', 'P-000002');
        $this->assignment = InternalAssignment::factory()->create([
            'vehicle_contract_id' => $this->assignedContract->id, 'driver_id' => $this->zoe->id, 'start_date' => '2026-11-02',
        ]);
        $this->zoe->update(['is_available' => true]);

        $this->travel(1)->minutes();
        $this->unowned = $this->vehicle(null, 'T-0005');

        // Un agent libre : actif, sans contrat ni affectation.
        $this->driver('Ali Libre', 'ali@chictuktuk.com', '+22990000006', 'P-000003');
        $this->travel(1)->minutes();
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        parent::tearDown();
    }

    public function test_proprietaires(): void
    {
        $this->snapshot(self::DIR, 'owners-index', $this->ownerVehiclesSorted($this->admin()->getJson('/api/v1/admin/owners')));
        $this->snapshot(self::DIR, 'owners-index-active', $this->ownerVehiclesSorted($this->admin()->getJson('/api/v1/admin/owners?filter[is_active]=1&sort=name')));
        $this->snapshot(self::DIR, 'owners-index-page-2', $this->ownerVehiclesSorted($this->admin()->getJson('/api/v1/admin/owners?page=2&per_page=1')));
        $this->snapshot(self::DIR, 'owners-available-vehicles', $this->admin()->getJson('/api/v1/admin/owners/available-vehicles'));
        $this->snapshot(self::DIR, 'owners-available-vehicles-for-paul', $this->admin()->getJson("/api/v1/admin/owners/available-vehicles?owner_id={$this->paul->id}"));
        $this->snapshot(self::DIR, 'owners-show', $this->admin()->getJson("/api/v1/admin/owners/{$this->paul->id}"));
        $this->snapshot(self::DIR, 'owners-dossier', $this->admin()->getJson("/api/v1/admin/owners/{$this->paul->id}/dossier"));

        $store = $this->admin()->postJson('/api/v1/admin/owners', [
            'name' => 'Nouveau Proprio', 'email' => 'nouveau@chictuktuk.com', 'phone' => '+22990000007',
            'password' => 'MotDePasse2026!', 'adresse' => 'Porto-Novo', 'is_active' => true,
            'vehicle' => null, 'confirm_transfer' => false,
        ]);
        $this->snapshot(self::DIR, 'owners-store', $store);
        $id = $store->json('id');

        $this->snapshot(self::DIR, 'owners-update', $this->admin()->putJson("/api/v1/admin/owners/{$id}", [
            'name' => 'Nouveau Proprio Bis', 'email' => 'nouveau@chictuktuk.com', 'phone' => '+22990000007',
            'adresse' => 'Ouidah', 'vehicles' => [], 'add_vehicle' => null, 'confirm_transfer' => false,
        ]));
        $this->snapshot(self::DIR, 'owners-toggle-status', $this->admin()->postJson("/api/v1/admin/owners/{$id}/toggle-status", ['is_active' => false]));
        $this->snapshot(self::DIR, 'owners-password', $this->admin()->postJson("/api/v1/admin/owners/{$id}/password", [
            'password' => 'Nouveau2026!', 'password_confirmation' => 'Nouveau2026!',
        ]));
        $this->admin()->deleteJson("/api/v1/admin/owners/{$id}")->assertNoContent();
    }

    public function test_vehicules(): void
    {
        $this->snapshot(self::DIR, 'vehicles-index', $this->admin()->getJson('/api/v1/admin/vehicles'));
        $this->snapshot(self::DIR, 'vehicles-index-owner', $this->admin()->getJson("/api/v1/admin/vehicles?filter[owner_id]={$this->paul->id}&sort=-vehicle_number"));
        $this->snapshot(self::DIR, 'vehicles-show-driven', $this->admin()->getJson("/api/v1/admin/vehicles/{$this->driven->id}"));
        $this->snapshot(self::DIR, 'vehicles-show-preparing', $this->admin()->getJson("/api/v1/admin/vehicles/{$this->preparing->id}"));
        $this->snapshot(self::DIR, 'vehicles-show-settled', $this->admin()->getJson("/api/v1/admin/vehicles/{$this->settled->id}"));

        $store = $this->admin()->postJson('/api/v1/admin/vehicles', ['vehicle_number' => 'T-0010', 'vehicle_type' => 'tricycle', 'notes' => 'Neuf']);
        $this->snapshot(self::DIR, 'vehicles-store', $store);
        $id = $store->json('id');
        $this->snapshot(self::DIR, 'vehicles-update', $this->admin()->putJson("/api/v1/admin/vehicles/{$id}", [
            'vehicle_number' => 'T-0011', 'vehicle_type' => 'moto', 'notes' => null,
        ]));
        $this->admin()->deleteJson("/api/v1/admin/vehicles/{$id}")->assertNoContent();
    }

    public function test_contrats(): void
    {
        $base = '/api/v1/admin/vehicle-contracts';

        $this->snapshot(self::DIR, 'contracts-index', $this->admin()->getJson($base));
        $this->snapshot(self::DIR, 'contracts-index-sorted', $this->admin()->getJson("{$base}?sort=start_date&per_page=2"));
        $this->snapshot(self::DIR, 'contracts-defaults', $this->admin()->getJson("{$base}/defaults"));
        $this->snapshot(self::DIR, 'contracts-show-active', $this->admin()->getJson("{$base}/{$this->activeContract->id}"));
        $this->snapshot(self::DIR, 'contracts-show-pending', $this->admin()->getJson("{$base}/{$this->pendingContract->id}"));
        $this->snapshot(self::DIR, 'contracts-show-settled', $this->admin()->getJson("{$base}/{$this->settledContract->id}"));

        $store = $this->admin()->postJson($base, [
            'vehicle_id' => $this->ritaFree->id, 'pending' => true, 'contract_months' => 24, 'total_amount' => 3_100_000,
            'unlimited_internet' => 5_000, 'spotify_premium' => 2_500, 'manager_remuneration' => 20_000, 'notes' => 'Essai',
        ]);
        $this->snapshot(self::DIR, 'contracts-store', $store);
        $id = $store->json('contract.id');
        $this->snapshot(self::DIR, 'contracts-update', $this->admin()->putJson("{$base}/{$id}", [
            'vehicle_id' => $this->ritaFree->id, 'status' => 'pending', 'contract_months' => 24, 'total_amount' => 3_100_000,
            'unlimited_internet' => 5_000, 'spotify_premium' => 2_500, 'manager_remuneration' => 20_000, 'notes' => 'Relu',
        ]));
        $this->snapshot(self::DIR, 'contracts-invested-amount', $this->admin()->patchJson("{$base}/{$id}/invested-amount", ['invested_amount' => 1_650_000]));
        $this->admin()->deleteJson("{$base}/{$id}")->assertNoContent();

        $this->activeContract->update(['revenue_reached_month' => '2026-11-01', 'charges_reached_month' => '2026-11-01']);
        $this->snapshot(self::DIR, 'contracts-settle', $this->admin()->postJson("{$base}/{$this->activeContract->id}/settle"));
    }

    public function test_preparation(): void
    {
        $base = "/api/v1/admin/vehicle-contracts/{$this->pendingContract->id}/preparation-steps";

        $add = $this->admin()->postJson($base, ['label' => 'Pose du GPS']);
        $this->snapshot(self::DIR, 'preparation-store', $add);
        $step = VehicleContractPreparationStep::query()->where('label', 'Pose du GPS')->sole();

        $this->snapshot(self::DIR, 'preparation-rename', $this->admin()->patchJson("{$base}/{$step->id}", ['label' => 'Pose du traceur']));
        $this->snapshot(self::DIR, 'preparation-done', $this->admin()->patchJson("{$base}/{$step->id}", ['done_on' => '2026-12-07']));
        $this->snapshot(self::DIR, 'preparation-undone', $this->admin()->patchJson("{$base}/{$step->id}", ['done_on' => null]));
        $this->snapshot(self::DIR, 'preparation-proof-attach', $this->admin()->post("{$base}/{$step->id}/proof", [
            'file' => UploadedFile::fake()->create('traceur.pdf', 12, 'application/pdf'),
        ], ['Accept' => 'application/json']));
        $this->snapshot(self::DIR, 'preparation-proof-remove', $this->admin()->deleteJson("{$base}/{$step->id}/proof"));
        $this->snapshot(self::DIR, 'preparation-destroy', $this->admin()->deleteJson("{$base}/{$step->id}"));

        $proof = $this->admin()->get("{$base}/{$this->doneStep->id}/proof");
        $proof->assertOk();
        $this->assertSame('attachment; filename=wifi.pdf', $proof->headers->get('Content-Disposition'));
    }

    public function test_affectation_interne(): void
    {
        $this->snapshot(self::DIR, 'internal-available-drivers', $this->admin()->getJson('/api/v1/admin/internal-assignments/available-drivers'));
        $this->snapshot(self::DIR, 'internal-end', $this->admin()->postJson("/api/v1/admin/internal-assignments/{$this->assignment->id}/end", ['end_date' => '2026-12-07']));
        $ali = Driver::query()->where('license_number', 'P-000003')->sole();
        $this->snapshot(self::DIR, 'internal-store', $this->admin()->postJson("/api/v1/admin/vehicle-contracts/{$this->assignedContract->id}/internal-assignments", [
            'driver_id' => $ali->id, 'start_date' => '2026-12-08', 'notes' => 'Remplacement',
        ]));
    }

    public function test_reglages(): void
    {
        $this->snapshot(self::DIR, 'settings-contracts-show', $this->admin()->getJson('/api/v1/admin/settings/vehicle-contracts'));
        $this->snapshot(self::DIR, 'settings-contracts-update', $this->admin()->putJson('/api/v1/admin/settings/vehicle-contracts', [
            'terms' => [
                ['months' => 24, 'total_amount' => 3_100_000, 'daily_amount' => 6112, 'daily_tax' => 241, 'invested_amount' => 1_799_500],
                ['months' => 30, 'total_amount' => 3_604_872, 'daily_amount' => 5691, 'daily_tax' => 229, 'invested_amount' => 1_799_500],
            ],
            'unlimited_internet' => 5_000, 'spotify_premium' => 3_000, 'manager_remuneration' => 20_000,
        ]));
        $this->snapshot(self::DIR, 'settings-preparation-show', $this->admin()->getJson('/api/v1/admin/settings/preparation-steps'));
        $this->snapshot(self::DIR, 'settings-preparation-update', $this->admin()->putJson('/api/v1/admin/settings/preparation-steps', [
            'steps' => [['id' => null, 'label' => 'Pose GPS'], ['id' => null, 'label' => 'Assurance']],
        ]));
    }

    public function test_proprietaire(): void
    {
        $base = '/api/v1/owner/vehicles';

        $this->snapshot(self::DIR, 'owner-vehicles', $this->owner()->getJson($base));
        $this->snapshot(self::DIR, 'owner-vehicle-driven', $this->owner()->getJson("{$base}/{$this->driven->id}"));
        $this->snapshot(self::DIR, 'owner-vehicle-preparing', $this->owner()->getJson("{$base}/{$this->preparing->id}"));
        $this->snapshot(self::DIR, 'owner-vehicle-settled', $this->owner()->getJson("{$base}/{$this->settled->id}"));
        $this->snapshot(self::DIR, 'owner-vehicle-pauses', $this->owner()->getJson("{$base}/{$this->driven->id}/pauses"));
        $this->snapshot(self::DIR, 'owner-vehicle-payments', $this->owner()->getJson("{$base}/{$this->driven->id}/payments"));
        $this->snapshot(self::DIR, 'owner-vehicle-payments-no-contract', $this->owner()->getJson("{$base}/{$this->preparing->id}/payments"));
        $this->snapshot(self::DIR, 'owner-vehicle-payment-list', $this->owner()->getJson("{$base}/{$this->driven->id}/payment-list"));
        $this->snapshot(self::DIR, 'owner-vehicle-payment-list-page-2', $this->owner()->getJson("{$base}/{$this->driven->id}/payment-list?page=2"));

        $proof = $this->owner()->get("{$base}/{$this->preparing->id}/preparation-steps/{$this->doneStep->id}/proof");
        $proof->assertOk();
        $this->assertSame('attachment; filename=wifi.pdf', $proof->headers->get('Content-Disposition'));
    }

    public function test_refus(): void
    {
        $foreign = "/api/v1/owner/vehicles/{$this->ritaFree->id}";
        $this->snapshot(self::DIR, 'refus-owner-foreign-show', $this->owner()->getJson($foreign));
        $this->snapshot(self::DIR, 'refus-owner-foreign-pauses', $this->owner()->getJson("{$foreign}/pauses"));
        $this->snapshot(self::DIR, 'refus-owner-foreign-payments', $this->owner()->getJson("{$foreign}/payments"));
        $this->snapshot(self::DIR, 'refus-owner-foreign-payment-list', $this->owner()->getJson("{$foreign}/payment-list"));

        // Une étape avec preuve sur un contrat en cours : la frise a disparu pour le propriétaire.
        Storage::disk('local')->put("preparation/{$this->activeContract->id}/vieux.pdf", '%PDF-1.4 vieux');
        $activeStep = VehicleContractPreparationStep::factory()->done('2026-09-30')->create([
            'vehicle_contract_id' => $this->activeContract->id,
            'proof_path' => "preparation/{$this->activeContract->id}/vieux.pdf", 'proof_original_name' => 'vieux.pdf',
        ]);
        $this->snapshot(self::DIR, 'refus-owner-proof-in-service', $this->owner()->getJson("/api/v1/owner/vehicles/{$this->driven->id}/preparation-steps/{$activeStep->id}/proof"));

        Storage::disk('local')->delete($this->doneStep->proof_path);
        $this->snapshot(self::DIR, 'refus-owner-proof-missing', $this->owner()->getJson("/api/v1/owner/vehicles/{$this->preparing->id}/preparation-steps/{$this->doneStep->id}/proof"));
        $this->snapshot(self::DIR, 'refus-admin-proof-missing', $this->admin()->getJson("/api/v1/admin/vehicle-contracts/{$this->pendingContract->id}/preparation-steps/{$this->doneStep->id}/proof"));

        $this->snapshot(self::DIR, 'refus-contract-on-driven-vehicle', $this->admin()->postJson('/api/v1/admin/vehicle-contracts', [
            'vehicle_id' => $this->driven->id, 'contract_months' => 24, 'total_amount' => 3_100_000, 'start_date' => '2026-12-08',
        ]));
        $this->snapshot(self::DIR, 'refus-owner-not-deletable', $this->admin()->deleteJson("/api/v1/admin/owners/{$this->paul->id}"));
        $this->snapshot(self::DIR, 'refus-preparation-locked', $this->admin()->patchJson(
            "/api/v1/admin/vehicle-contracts/{$this->activeContract->id}/preparation-steps/{$activeStep->id}", ['label' => 'Autre'],
        ));
        $this->snapshot(self::DIR, 'refus-vehicle-already-driven', $this->admin()->postJson("/api/v1/admin/vehicle-contracts/{$this->activeContract->id}/internal-assignments", [
            'driver_id' => $this->zoe->id, 'start_date' => '2026-12-08',
        ]));
        $this->snapshot(self::DIR, 'refus-driver-already-assigned', $this->admin()->postJson("/api/v1/admin/vehicle-contracts/{$this->pendingContract->id}/internal-assignments", [
            'driver_id' => $this->zoe->id, 'start_date' => '2026-12-08',
        ]));
        $this->snapshot(self::DIR, 'refus-list-sort', $this->admin()->getJson('/api/v1/admin/vehicles?sort=inconnu'));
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

    private function driver(string $name, string $email, string $phone, string $license): Driver
    {
        $user = $this->account(Profil::Driver, $name, $email, $phone);
        $user->assignRole('driver');

        return Driver::factory()->create(['user_id' => $user->id, 'license_number' => $license]);
    }

    private function vehicle(?User $owner, string $number): Vehicle
    {
        return Vehicle::factory()->create(['owner_id' => $owner?->id, 'vehicle_number' => $number]);
    }

    /** @param  array<string, mixed>  $overrides */
    private function contract(Vehicle $vehicle, array $overrides): VehicleContract
    {
        return VehicleContract::factory()->forVehicle($vehicle)->create($overrides);
    }

    /**
     * Les véhicules d'un propriétaire dans la liste n'ont pas d'ordre (relation sans `orderBy`,
     * avant comme après le rangement) : PostgreSQL les rend dans l'ordre physique des lignes,
     * qui dépend des tests passés avant. Triés ici par immatriculation, pour ces seuls instantanés.
     */
    private function ownerVehiclesSorted(TestResponse $response): TestResponse
    {
        $body = $response->json();
        foreach ($body['owners'] as &$owner) {
            usort($owner['vehicles'], fn (array $a, array $b) => strcmp($a['vehicle_number'], $b['vehicle_number']));
        }

        return TestResponse::fromBaseResponse(response()->json($body, $response->status()));
    }

    /** Voir NotificationsApiTest : le garde mémorise l'utilisateur entre deux requêtes. */
    private function admin(): static
    {
        return $this->as($this->adminToken);
    }

    private function owner(): static
    {
        return $this->as($this->ownerToken);
    }

    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}
