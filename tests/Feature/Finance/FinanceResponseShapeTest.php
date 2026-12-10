<?php

namespace Tests\Feature\Finance;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Application\Actions\ValidateRemunerationStatement;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Carbon\Carbon;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 39 routes de Finance ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/finance-responses`,
 * statut compris. Les fichiers (PDF, preuves) sont vérifiés par leur statut et leurs
 * en-têtes. Horloge fixée au lundi 2026-12-07 ; toutes les valeurs qu'une fabrique tirerait
 * au hasard (noms, immatriculations, numéros de course) sont posées à la main.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class FinanceResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'finance-responses';

    private const DAILY = 5000;

    private string $adminToken;

    private string $ownerToken;

    private string $driverToken;

    private Driver $driver;

    private DriverContract $driverContract;

    private VehicleContract $contract;

    private Vehicle $vehicle;

    private RemunerationStatement $october;

    private RemunerationStatement $november;

    private RemunerationStatement $foreignStatement;

    private OwnerDisbursement $disbursement;

    private Commission $commission;

    /** @var array<string, Payment> les paiements en attente de décembre, par jour */
    private array $december = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-07 08:00:00');
        $draw = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$draw): string {
            $draw++;

            return substr(str_repeat(strtoupper(base_convert((string) (1_000_000 + $draw), 10, 36)), 64), 0, $length);
        });
        config(['remuneration.first_month' => '2026-09', 'remuneration.owner_visible' => true, 'remuneration.disbursement_notify_from' => null]);
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();
        Queue::fake();
        Storage::fake('local');

        $admin = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $admin->assignRole('admin');
        $this->adminToken = $this->login('awa@chictuktuk.com');

        $owner = $this->account(Profil::Owner, 'Paul Proprio', 'paul@chictuktuk.com', '+22990000002');
        $owner->assignRole('proprietaire');
        $this->ownerToken = $this->login('paul@chictuktuk.com');
        $other = $this->account(Profil::Owner, 'Rita Proprio', 'rita@chictuktuk.com', '+22990000003');
        $other->assignRole('proprietaire');

        $driverUser = $this->account(Profil::Driver, 'Koffi Agent', 'koffi@chictuktuk.com', '+22990000004');
        $driverUser->assignRole('driver');
        $this->driver = Driver::factory()->create(['user_id' => $driverUser->id, 'license_number' => 'P-000001']);
        $this->driverToken = $this->login('koffi@chictuktuk.com');

        $this->vehicle = Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => 'T-0001']);
        $this->contract = $this->vehicleContract($this->vehicle, $owner, self::DAILY);
        $this->driverContract = DriverContract::factory()->create([
            'driver_id' => $this->driver->id, 'vehicle_id' => $this->vehicle->id,
            'vehicle_contract_id' => $this->contract->id, 'start_date' => '2026-10-01',
        ]);

        // Octobre et novembre payés jour par jour ; un doublon annulé le 30/11 ; décembre en attente.
        foreach (['2026-10-01', '2026-11-01'] as $month) {
            $day = Carbon::parse($month);
            while ($day->month === Carbon::parse($month)->month) {
                if ($day->isWeekday()) {
                    $this->payment($day->toDateString(), 'completed');
                }
                $day->addDay();
            }
        }
        $this->payment('2026-11-30', 'cancelled');
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $day) {
            $this->december[$day] = $this->payment($day, 'pending');
        }

        // La fiche d'octobre validée sans envoi, son PDF rangé ; le brouillon de novembre.
        $this->october = $this->validated(RemunerationStatement::factory()->for($this->contract, 'contract')->create(['month' => '2026-10-01']), $admin);
        $this->november = RemunerationStatement::factory()->for($this->contract, 'contract')->create(['month' => '2026-11-01']);

        // Rita : un véhicule sans recettes, sous contrat depuis septembre, une fiche validée. Un
        // mois que Paul n'a pas : la liste trie par mois seul, deux fiches du même mois se
        // départageraient par leur uuid, tiré au hasard.
        $otherVehicle = Vehicle::factory()->create(['owner_id' => $other->id, 'vehicle_number' => 'T-0002']);
        $this->foreignStatement = $this->validated(
            RemunerationStatement::factory()->for($this->vehicleContract($otherVehicle, $other, 0, '2026-09-01'), 'contract')->create(['month' => '2026-09-01']),
            $admin,
        );

        // Deux courses terminées : une commission due, une annulée. La liste trie par création :
        // une minute d'écart, sans quoi l'uuid départagerait.
        $this->commission('Course Deux', 'cancelled', '2026-12-03');
        $this->travel(1)->minutes();
        $this->commission = $this->commission('Course Une', 'active', '2026-12-04');
        $this->travel(1)->minutes();

        Storage::disk('local')->put("disbursements/{$this->contract->id}/preuve.pdf", '%PDF-1.4 preuve');
        $this->disbursement = OwnerDisbursement::create([
            'vehicle_contract_id' => $this->contract->id, 'paid_on' => '2026-11-10', 'amount' => 50_000,
            'method' => 'mobile_money', 'reference' => 'MM-001', 'note' => 'Premier versement',
            'proof_path' => "disbursements/{$this->contract->id}/preuve.pdf", 'proof_original_name' => 'preuve.pdf',
            'proof_mime_type' => 'application/pdf', 'proof_size' => 15, 'status' => 'recorded', 'created_by' => $admin->id,
        ]);
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();
        parent::tearDown();
    }

    public function test_paiements_lectures(): void
    {
        $somePayment = Payment::query()->whereDate('payment_date', '2026-11-02')->firstOrFail();

        $this->snapshot(self::DIR, 'payments-index', $this->admin()->getJson('/api/v1/admin/payments'));
        $this->snapshot(self::DIR, 'payments-index-cancelled', $this->admin()->getJson('/api/v1/admin/payments?filter[status]=cancelled'));
        $this->snapshot(self::DIR, 'payments-index-page-2', $this->admin()->getJson('/api/v1/admin/payments?page=2&per_page=5'));
        $this->snapshot(self::DIR, 'payments-show', $this->admin()->getJson("/api/v1/admin/payments/{$somePayment->id}"));
        $this->snapshot(self::DIR, 'payable-drivers', $this->admin()->getJson('/api/v1/admin/payments/payable-drivers'));
        $this->snapshot(self::DIR, 'payable-drivers-contract', $this->admin()->getJson('/api/v1/admin/payments/payable-drivers?type=contract'));
        $this->snapshot(self::DIR, 'payable-driver-subscriptions', $this->admin()->getJson("/api/v1/admin/payments/payable-drivers/{$this->driver->id}/subscriptions"));
    }

    public function test_paiements_ecritures(): void
    {
        $first = $this->december['2026-12-01']->id;
        $second = $this->december['2026-12-02']->id;
        $third = $this->december['2026-12-03']->id;
        $fourth = $this->payment('2026-12-04', 'pending')->id;

        $this->snapshot(self::DIR, 'payments-store', $this->admin()->postJson('/api/v1/admin/payments', [
            'driver_id' => $this->driver->id, 'payment_type' => 'commission', 'amount' => 500,
            'payment_method' => 'mobile_money', 'payment_date' => '2026-12-05',
        ]));
        $this->snapshot(self::DIR, 'payments-update', $this->admin()->putJson("/api/v1/admin/payments/{$second}", [
            'amount' => self::DAILY, 'payment_method' => 'cash', 'payment_date' => '2026-12-02', 'notes' => 'Vu',
        ]));
        $this->snapshot(self::DIR, 'payments-validate', $this->admin()->postJson("/api/v1/admin/payments/{$first}/validate", ['collected_on' => '2026-12-02']));
        $this->snapshot(self::DIR, 'payments-collected-on', $this->admin()->patchJson("/api/v1/admin/payments/{$first}/collected-on", ['collected_on' => '2026-12-03']));
        $this->snapshot(self::DIR, 'payments-cancel', $this->admin()->postJson("/api/v1/admin/payments/{$first}/cancel"));
        $this->snapshot(self::DIR, 'payments-validate-batch', $this->admin()->postJson('/api/v1/admin/payments/validate-batch', [
            'payment_ids' => [$second], 'collected_on' => '2026-12-04',
        ]));
        $this->snapshot(self::DIR, 'payments-cancel-batch', $this->admin()->postJson('/api/v1/admin/payments/cancel-batch', [
            'payment_ids' => [$third], 'reason' => 'Doublon',
        ]));
        $this->snapshot(self::DIR, 'payments-purge-cancelled', $this->admin()->deleteJson('/api/v1/admin/payments/cancelled', [
            'payment_ids' => [$first, $third],
        ]));
        $this->admin()->deleteJson("/api/v1/admin/payments/{$fourth}")->assertNoContent();
    }

    public function test_generation(): void
    {
        $this->snapshot(self::DIR, 'generation-preview', $this->admin()->postJson("/api/v1/admin/driver-contracts/{$this->driverContract->id}/payments/preview", [
            'from' => '2026-11-30', 'to' => '2026-12-04',
        ]));
        $this->snapshot(self::DIR, 'generation-generate', $this->admin()->postJson("/api/v1/admin/driver-contracts/{$this->driverContract->id}/payments/generate", [
            'from' => '2026-11-30', 'to' => '2026-12-04', 'expected' => ['2026-12-04'],
        ]));
    }

    public function test_commissions(): void
    {
        $this->snapshot(self::DIR, 'commissions-index', $this->admin()->getJson('/api/v1/admin/commissions'));
        $this->snapshot(self::DIR, 'commissions-show', $this->admin()->getJson("/api/v1/admin/commissions/{$this->commission->id}"));
        $this->snapshot(self::DIR, 'commissions-cancel', $this->admin()->postJson("/api/v1/admin/commissions/{$this->commission->id}/cancel"));
    }

    public function test_fiches(): void
    {
        $base = '/api/v1/admin/remuneration-statements';

        $this->snapshot(self::DIR, 'statements-index', $this->admin()->getJson($base));
        $this->snapshot(self::DIR, 'statements-show-draft', $this->admin()->getJson("{$base}/{$this->november->id}"));
        $this->snapshot(self::DIR, 'statements-show-validated', $this->admin()->getJson("{$base}/{$this->october->id}"));
        $this->snapshot(self::DIR, 'statements-update', $this->admin()->patchJson("{$base}/{$this->november->id}", ['note' => 'Relue']));
        $this->snapshot(self::DIR, 'statements-generate', $this->admin()->postJson("{$base}/generate", [
            'month' => '2026-11', 'vehicle_contract_id' => $this->foreignStatement->vehicle_contract_id,
        ]));
        $this->snapshot(self::DIR, 'statements-validate', $this->admin()->postJson("{$base}/{$this->november->id}/validate", ['send' => false]));
        $this->snapshot(self::DIR, 'statements-send', $this->admin()->postJson("{$base}/{$this->november->id}/send"));
        $this->snapshot(self::DIR, 'statements-cancel', $this->admin()->postJson("{$base}/{$this->november->id}/cancel", ['reason' => 'Erreur de saisie']));
        $this->snapshot(self::DIR, 'statements-purge-cancelled', $this->admin()->deleteJson("{$base}/cancelled"));
        $this->snapshot(self::DIR, 'statements-regenerate-pdf', $this->admin()->postJson("{$base}/{$this->october->id}/pdf"));

        $pdf = $this->admin()->get("{$base}/{$this->october->id}/pdf");
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('inline; filename="FR-2026-10-001.pdf"', $pdf->headers->get('Content-Disposition'));
    }

    public function test_versements_admin(): void
    {
        $this->snapshot(self::DIR, 'disbursements-index', $this->admin()->getJson("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements"));
        $this->snapshot(self::DIR, 'disbursements-store', $this->admin()->post("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements", [
            'paid_on' => '2026-12-04', 'amount' => 10_000, 'method' => 'bank_transfer', 'reference' => 'VIR-002',
            'proof' => UploadedFile::fake()->create('virement.pdf', 12, 'application/pdf'),
        ], ['Accept' => 'application/json']));
        $this->snapshot(self::DIR, 'disbursements-update', $this->admin()->patchJson("/api/v1/admin/disbursements/{$this->disbursement->id}", ['note' => 'Corrigé']));
        $this->snapshot(self::DIR, 'disbursements-contracts', $this->admin()->getJson('/api/v1/admin/disbursements/contracts'));

        $proof = $this->admin()->get("/api/v1/admin/disbursements/{$this->disbursement->id}/proof");
        $proof->assertOk();
        $this->assertSame('attachment; filename=preuve.pdf', $proof->headers->get('Content-Disposition'));

        $this->snapshot(self::DIR, 'disbursements-cancel', $this->admin()->postJson("/api/v1/admin/disbursements/{$this->disbursement->id}/cancel", ['reason' => 'Mauvais montant']));
    }

    public function test_agent(): void
    {
        $this->snapshot(self::DIR, 'driver-finance', $this->as($this->driverToken)->getJson('/api/v1/driver/finance'));
        $this->snapshot(self::DIR, 'driver-finance-page-2', $this->as($this->driverToken)->getJson('/api/v1/driver/finance?page=2'));
    }

    public function test_proprietaire(): void
    {
        $this->snapshot(self::DIR, 'owner-statements', $this->as($this->ownerToken)->getJson("/api/v1/owner/vehicles/{$this->vehicle->id}/statements"));
        $this->snapshot(self::DIR, 'owner-disbursements', $this->as($this->ownerToken)->getJson("/api/v1/owner/vehicles/{$this->vehicle->id}/disbursements"));
        $this->snapshot(self::DIR, 'owner-earnings', $this->as($this->ownerToken)->getJson('/api/v1/owner/earnings?from=2026-10-01&to=2026-12-07'));

        $pdf = $this->as($this->ownerToken)->get("/api/v1/owner/statements/{$this->october->id}/pdf");
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('attachment; filename="fiche-de-remuneration-FR-2026-10-001.pdf"', $pdf->headers->get('Content-Disposition'));

        $proof = $this->as($this->ownerToken)->get("/api/v1/owner/disbursements/{$this->disbursement->id}/proof");
        $proof->assertOk();
        $this->assertSame('attachment; filename=preuve.pdf', $proof->headers->get('Content-Disposition'));

        config(['remuneration.owner_visible' => false]);
        $this->snapshot(self::DIR, 'owner-statements-hidden', $this->as($this->ownerToken)->getJson("/api/v1/owner/vehicles/{$this->vehicle->id}/statements"));
        $this->snapshot(self::DIR, 'owner-disbursements-hidden', $this->as($this->ownerToken)->getJson("/api/v1/owner/vehicles/{$this->vehicle->id}/disbursements"));
    }

    public function test_refus(): void
    {
        $owner = $this->as($this->ownerToken);

        $this->snapshot(self::DIR, 'refus-owner-pdf-foreign', $owner->getJson("/api/v1/owner/statements/{$this->foreignStatement->id}/pdf"));
        $this->snapshot(self::DIR, 'refus-owner-pdf-draft', $this->as($this->ownerToken)->getJson("/api/v1/owner/statements/{$this->november->id}/pdf"));
        for ($i = 0; $i < 3; $i++) {
            $this->as($this->ownerToken)->get("/api/v1/owner/statements/{$this->october->id}/pdf")->assertOk();
        }
        $this->snapshot(self::DIR, 'refus-owner-pdf-limit', $this->as($this->ownerToken)->getJson("/api/v1/owner/statements/{$this->october->id}/pdf"));

        $path = $this->october->refresh()->pdf_path;
        $this->october->update(['pdf_path' => null]);
        $this->snapshot(self::DIR, 'refus-owner-pdf-not-ready', $this->as($this->ownerToken)->getJson("/api/v1/owner/statements/{$this->october->id}/pdf"));
        $this->october->update(['pdf_path' => $path, 'pdf_purged_at' => now()]);
        $this->snapshot(self::DIR, 'refus-owner-pdf-expired', $this->as($this->ownerToken)->getJson("/api/v1/owner/statements/{$this->october->id}/pdf"));
        $this->snapshot(self::DIR, 'refus-admin-pdf-expired', $this->admin()->getJson("/api/v1/admin/remuneration-statements/{$this->october->id}/pdf"));

        $this->snapshot(self::DIR, 'refus-regenerate-draft', $this->admin()->postJson("/api/v1/admin/remuneration-statements/{$this->november->id}/pdf"));
        $validated = Payment::query()->whereDate('payment_date', '2026-11-02')->firstOrFail();
        $this->snapshot(self::DIR, 'refus-payment-not-editable', $this->admin()->putJson("/api/v1/admin/payments/{$validated->id}", [
            'amount' => self::DAILY, 'payment_method' => 'cash', 'payment_date' => '2026-11-02',
        ]));
        $this->snapshot(self::DIR, 'refus-disbursement-exceeds', $this->admin()->postJson("/api/v1/admin/vehicle-contracts/{$this->contract->id}/disbursements", [
            'paid_on' => '2026-12-04', 'amount' => 1_000_000, 'method' => 'mobile_money',
        ]));
        $this->snapshot(self::DIR, 'refus-list-sort', $this->admin()->getJson('/api/v1/admin/payments?sort=inconnu'));

        $orphan = $this->account(Profil::Driver, 'Sans Profil', 'orphelin@chictuktuk.com', '+22990000009');
        $orphan->assignRole('driver');
        $this->snapshot(self::DIR, 'refus-driver-profile-missing', $this->as($this->login('orphelin@chictuktuk.com'))->getJson('/api/v1/driver/finance'));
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

    private function vehicleContract(Vehicle $vehicle, User $owner, int $daily, string $start = '2026-10-01'): VehicleContract
    {
        return VehicleContract::factory()->create([
            'vehicle_id' => $vehicle->id, 'owner_id' => $owner->id, 'start_date' => $start,
            'daily_amount' => $daily, 'daily_tax' => 0,
        ]);
    }

    private function payment(string $day, string $status): Payment
    {
        return Payment::factory()->onDay($day)->create([
            'driver_id' => $this->driver->id, 'vehicle_contract_id' => $this->contract->id,
            'driver_contract_id' => $this->driverContract->id, 'status' => $status,
            'amount' => self::DAILY, 'net_amount' => self::DAILY,
        ]);
    }

    /** Validée sans envoi, son PDF rangé à la main : la tâche en file ne tourne pas ici. */
    private function validated(RemunerationStatement $statement, User $admin): RemunerationStatement
    {
        $statement = app(ValidateRemunerationStatement::class)($statement, $admin, null, false)->refresh();
        $path = "statements/2026/{$statement->number}.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 fiche');
        $statement->update(['pdf_path' => $path, 'pdf_generated_at' => now()]);

        return $statement;
    }

    private function commission(string $client, string $status, string $date): Commission
    {
        $booking = Booking::factory()->completed($this->driver)->create([
            'client_name' => $client, 'from_location' => 'Dantokpa', 'to_location' => 'Étoile Rouge',
            'pickup_date' => $date, 'pickup_time' => '10:00',
        ]);

        return Commission::create([
            'driver_id' => $this->driver->id, 'booking_id' => $booking->id,
            'amount' => 750, 'date' => $date, 'status' => $status,
        ]);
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
