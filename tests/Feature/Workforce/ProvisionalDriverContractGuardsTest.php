<?php

namespace Tests\Feature\Workforce;

use App\Domains\Finance\Application\Actions\CheckPaymentData;
use App\Domains\Finance\Application\Actions\GenerateDailyContractPayments;
use App\Domains\Finance\Application\Actions\PlanDriverContractPayments;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Actions\AddHistoricalLeave;
use App\Domains\Workforce\Application\Actions\AddOngoingLeave;
use App\Domains\Workforce\Application\Actions\EndDriverContract;
use App\Domains\Workforce\Application\Actions\RequestLeave;
use App\Domains\Workforce\Application\Data\EndDriverContractData;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Shared\Http\ApiException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Un contrat agent au début provisoire ne produit ni paiement, ni pause, ni fin. */
class ProvisionalDriverContractGuardsTest extends TestCase
{
    use RefreshDatabase;

    private DriverContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $vehicleContract = VehicleContract::factory()->create(['start_date' => '2026-07-01']);
        $this->contract = DriverContract::factory()->forVehicleContract($vehicleContract)->provisional()->create(['start_date' => '2026-12-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function assertRefused(callable $call, string $code): void
    {
        try {
            $call();
            $this->fail("Refus {$code} attendu.");
        } catch (ApiException $e) {
            $this->assertSame(409, $e->status);
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_daily_generation_skips_a_provisional_contract(): void
    {
        $result = app(GenerateDailyContractPayments::class)(Carbon::parse('2026-12-08'));

        $this->assertSame(0, Payment::count());
        $this->assertSame(['generated' => 0, 'skipped' => 0, 'errors' => []], $result);
    }

    public function test_period_generation_and_preview_refuse_a_provisional_contract(): void
    {
        $this->assertRefused(
            fn () => app(PlanDriverContractPayments::class)($this->contract, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-08')),
            'DRIVER_CONTRACT_NOT_STARTED',
        );
    }

    public function test_manual_contract_payment_refused_on_a_provisional_contract(): void
    {
        $data = ['payment_type' => 'contract', 'driver_id' => $this->contract->driver_id, 'driver_contract_id' => $this->contract->id, 'amount' => 5691];

        $this->assertRefused(fn () => app(CheckPaymentData::class)($data), 'DRIVER_CONTRACT_NOT_STARTED');
    }

    public function test_driver_cannot_request_a_pause_before_the_effective_start(): void
    {
        $this->assertRefused(
            fn () => app(RequestLeave::class)($this->contract->driver, '2026-12-15', 2),
            'LEAVE_CONTRACT_NOT_STARTED',
        );
    }

    public function test_admin_cannot_add_ongoing_or_historical_pause_on_a_provisional_contract(): void
    {
        $admin = User::factory()->create();

        $this->assertRefused(fn () => app(AddOngoingLeave::class)($this->contract->driver, '2026-12-09', 2, $admin->id), 'LEAVE_CONTRACT_NOT_STARTED');
        $this->assertRefused(fn () => app(AddHistoricalLeave::class)($this->contract->driver, '2026-12-02', 2, $admin->id), 'LEAVE_CONTRACT_NOT_STARTED');
    }

    public function test_ending_a_provisional_contract_is_refused(): void
    {
        $this->assertRefused(
            fn () => app(EndDriverContract::class)($this->contract, new EndDriverContractData('2026-12-08', 'demission')),
            'DRIVER_CONTRACT_NOT_STARTED',
        );
    }
}
