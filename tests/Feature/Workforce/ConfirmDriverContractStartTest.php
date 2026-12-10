<?php

namespace Tests\Feature\Workforce;

use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Fleet\Domain\Models\VehiclePause;
use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Notification\Domain\Models\Notification;
use App\Domains\Workforce\Application\Actions\ConfirmDriverContractStart;
use App\Domains\Workforce\Application\Actions\PostponeDriverContractStart;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Le début effectif d'un contrat agent provisoire, et le report de sa date prévue. */
class ConfirmDriverContractStartTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());
        // Jeudi 10/12/2026, 11 h au Bénin.
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->owner = User::factory()->profil(Profil::Owner)->create(['name' => 'KINIGBE']);
        $this->vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id, 'vehicle_number' => '014']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function vehicleContract(string $status = 'pending'): VehicleContract
    {
        $contract = VehicleContract::factory()->create([
            'vehicle_id' => $this->vehicle->id, 'owner_id' => $this->owner->id, 'status' => $status,
            'start_date' => $status === 'pending' ? null : '2026-06-01', 'daily_amount' => 5691, 'daily_tax' => 229,
        ]);
        if ($status === 'pending') {
            VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => 'Assurance', 'position' => 1, 'done_on' => '2026-11-01']);
            VehicleContractPreparationStep::create(['vehicle_contract_id' => $contract->id, 'label' => PreparationSteps::AGENT_ARRIVAL_LABEL, 'position' => 2, 'is_agent_arrival' => true]);
        }

        return $contract;
    }

    private function provisional(VehicleContract $vehicleContract, string $planned = '2026-12-07'): DriverContract
    {
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => $planned]);
        DB::table('driver_contracts')->where('id', $contract->id)->update(['created_at' => '2026-12-03 09:00:00']);

        return $contract->refresh();
    }

    private function confirm(DriverContract $contract, string $date): DriverContract
    {
        return app(ConfirmDriverContractStart::class)($contract, $date)->contract;
    }

    private function ownerTitles(): array
    {
        return Notification::where('user_id', $this->owner->id)->pluck('title')->all();
    }

    public function test_confirm_activates_a_pending_owner_contract_at_the_real_date(): void
    {
        $vehicleContract = $this->vehicleContract();
        $contract = $this->confirm($this->provisional($vehicleContract), '2026-12-10');

        $this->assertFalse($contract->isProvisional());
        $this->assertSame('2026-12-10', $contract->start_date->toDateString());
        $vehicleContract->refresh();
        $this->assertSame('active', $vehicleContract->status);
        $this->assertSame('2026-12-10', $vehicleContract->start_date->toDateString());
        $arrival = $vehicleContract->preparationSteps()->where('is_agent_arrival', true)->first();
        $this->assertSame('2026-12-10', $arrival->done_on->toDateString());
        $this->assertContains('Véhicule en service', $this->ownerTitles());
    }

    public function test_confirm_with_a_past_date_generates_the_past_business_days(): void
    {
        $contract = $this->provisional($this->vehicleContract());

        $result = app(ConfirmDriverContractStart::class)($contract, '2026-12-07');

        $this->assertSame(3, $result->generatedPayments);
        $this->assertSame(
            ['2026-12-07', '2026-12-08', '2026-12-09'],
            Payment::where('driver_contract_id', $contract->id)->orderBy('payment_date')->get()->map(fn ($p) => $p->payment_date->toDateString())->all(),
        );
        $this->assertSame(['pending'], Payment::pluck('status')->unique()->values()->all());
    }

    public function test_confirm_after_the_evening_generation_also_generates_today(): void
    {
        // 23:40 au Bénin : la génération de 23:30 est passée sans ce contrat.
        Carbon::setTestNow('2026-12-10 22:40:00');
        $contract = $this->provisional($this->vehicleContract());

        $this->assertSame(4, app(ConfirmDriverContractStart::class)($contract, '2026-12-07')->generatedPayments);
        $this->assertSame(1, app(ConfirmDriverContractStart::class)($this->provisional($this->otherPending()), '2026-12-10')->generatedPayments);
    }

    private function otherPending(): VehicleContract
    {
        $this->vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id]);

        return $this->vehicleContract();
    }

    /** Une confirmation lancée juste avant 23:30 ne doit pas perdre le jour si la génération la double. */
    public function test_confirm_shortly_before_the_evening_generation_also_generates_today(): void
    {
        // 23:10 au Bénin.
        Carbon::setTestNow('2026-12-10 22:10:00');

        $this->assertSame(1, app(ConfirmDriverContractStart::class)($this->provisional($this->vehicleContract(), '2026-12-10'), '2026-12-10')->generatedPayments);
    }

    /** Une fiche validée a figé les jours de son mois : la date réelle ne peut pas y tomber. */
    public function test_confirm_refuses_a_date_in_a_month_with_a_validated_statement(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $vehicleContract = $this->vehicleContract('active');
        $contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => '2026-11-28']);
        DB::table('driver_contracts')->where('id', $contract->id)->update(['created_at' => '2026-11-27 09:00:00']);
        RemunerationStatement::factory()->for($vehicleContract, 'contract')->validated()->create(['month' => '2026-11-01']);

        $this->expectValidation(fn () => $this->confirm($contract->refresh(), '2026-11-30'));
        $this->assertTrue($contract->fresh()->isProvisional());
        $this->assertSame(0, Payment::count());

        $this->assertFalse($this->confirm($contract->refresh(), '2026-12-01')->isProvisional());
    }

    public function test_confirm_today_generates_nothing_before_the_evening(): void
    {
        $contract = $this->provisional($this->vehicleContract(), '2026-12-10');

        $this->assertSame(0, app(ConfirmDriverContractStart::class)($contract, '2026-12-10')->generatedPayments);
        $this->assertSame(0, Payment::count());
    }

    public function test_confirm_ends_the_agent_change_pause_the_day_before(): void
    {
        $vehicleContract = $this->vehicleContract('active');
        $this->vehicle->update(['is_active' => false]);
        $pause = VehiclePause::factory()->forContract($vehicleContract)->create(['start_date' => '2026-11-20', 'end_date' => null, 'reason_type' => 'agent_change']);

        $this->confirm($this->provisional($vehicleContract), '2026-12-08');

        $this->assertSame('2026-12-07', $pause->refresh()->end_date->toDateString());
        $this->assertTrue((bool) $this->vehicle->refresh()->is_active);
    }

    public function test_confirm_ends_an_internal_assignment_the_day_before(): void
    {
        $vehicleContract = $this->vehicleContract();
        $assignment = InternalAssignment::factory()->create(['vehicle_contract_id' => $vehicleContract->id, 'start_date' => '2026-12-01']);

        $this->confirm($this->provisional($vehicleContract), '2026-12-08');

        $this->assertSame('2026-12-07', $assignment->refresh()->end_date->toDateString());
    }

    public function test_confirm_twice_is_refused(): void
    {
        $contract = $this->provisional($this->vehicleContract());
        $this->confirm($contract, '2026-12-07');

        try {
            $this->confirm($contract, '2026-12-07');
            $this->fail('La seconde confirmation devait être refusée.');
        } catch (ApiException $e) {
            $this->assertSame('DRIVER_CONTRACT_ALREADY_STARTED', $e->errorCode);
        }
        $this->assertSame(3, Payment::count());
    }

    public function test_confirm_refuses_a_future_date_or_a_date_before_the_contract_creation(): void
    {
        $contract = $this->provisional($this->vehicleContract());

        foreach (['2026-12-11', '2026-12-02'] as $date) {
            try {
                $this->confirm($contract, $date);
                $this->fail("{$date} devait être refusée.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('start_date', $e->errors());
            }
        }
        $this->assertTrue($contract->refresh()->isProvisional());
    }

    public function test_postpone_updates_the_date_and_notifies_the_owner(): void
    {
        $contract = app(PostponeDriverContractStart::class)($this->provisional($this->vehicleContract()), '2026-12-14');

        $this->assertSame('2026-12-14', $contract->start_date->toDateString());
        $this->assertTrue($contract->isProvisional());
        $notification = Notification::where('user_id', $this->owner->id)->sole();
        $this->assertSame('Arrivée de votre agent reportée', $notification->title);
        $this->assertStringContainsString('14/12/2026', $notification->message);
    }

    public function test_postpone_to_the_same_date_is_refused_without_notifying(): void
    {
        $contract = $this->provisional($this->vehicleContract(), '2026-12-14');

        $this->expectValidation(fn () => app(PostponeDriverContractStart::class)($contract, '2026-12-14'));
        $this->assertSame(0, Notification::where('user_id', $this->owner->id)->count());
    }

    public function test_postpone_refuses_a_confirmed_contract_and_a_past_date(): void
    {
        $vehicleContract = $this->vehicleContract();
        $this->expectValidation(fn () => app(PostponeDriverContractStart::class)($this->provisional($vehicleContract), '2026-12-09'));

        $confirmed = DriverContract::factory()->forVehicleContract($this->vehicleContract('active'))->create();
        try {
            app(PostponeDriverContractStart::class)($confirmed, '2026-12-14');
            $this->fail('Un contrat confirmé ne se reporte pas.');
        } catch (ApiException $e) {
            $this->assertSame('DRIVER_CONTRACT_ALREADY_STARTED', $e->errorCode);
        }
    }

    private function expectValidation(callable $call): void
    {
        try {
            $call();
            $this->fail('Refus de validation attendu.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('start_date', $e->errors());
        }
    }

    private function login(array $permissions): self
    {
        Auth::forgetGuards();
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function test_routes_require_edit_contracts(): void
    {
        $contract = $this->provisional($this->vehicleContract());

        $this->login(['view-contracts'])->postJson("/api/v1/admin/driver-contracts/{$contract->id}/confirm-start", ['start_date' => '2026-12-10'])->assertForbidden();
        $this->login(['view-contracts'])->postJson("/api/v1/admin/driver-contracts/{$contract->id}/postpone-start", ['start_date' => '2026-12-14'])->assertForbidden();
        $this->login(['edit-contracts', 'view-contracts'])->postJson("/api/v1/admin/driver-contracts/{$contract->id}/confirm-start", [])->assertUnprocessable()->assertJsonValidationErrors('start_date');
    }

    public function test_both_gestures_are_journaled(): void
    {
        $contract = $this->provisional($this->vehicleContract());

        $this->login(['edit-contracts', 'view-contracts'])->postJson("/api/v1/admin/driver-contracts/{$contract->id}/postpone-start", ['start_date' => '2026-12-14'])
            ->assertOk()->assertJsonPath('contract.is_provisional', true);
        $this->login(['edit-contracts', 'view-contracts'])->postJson("/api/v1/admin/driver-contracts/{$contract->id}/confirm-start", ['start_date' => '2026-12-07'])
            ->assertOk()->assertJsonPath('contract.is_provisional', false);

        $this->assertDatabaseHas('activity_log', ['event' => 'driver.contract_start_postponed', 'subject_id' => $contract->id]);
        $this->assertDatabaseHas('activity_log', ['event' => 'driver.contract_start_confirmed', 'subject_id' => $contract->id]);
    }
}
