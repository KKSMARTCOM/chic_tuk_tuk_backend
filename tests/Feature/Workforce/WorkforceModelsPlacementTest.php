<?php

namespace Tests\Feature\Workforce;

use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les modèles de Workforce vivent dans leur domaine, sous les mêmes alias stockés (2026-12). */
class WorkforceModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    private const MODELS = [Driver::class, DriverContract::class, LeaveRequest::class];

    public function test_les_modeles_de_workforce_vivent_dans_leur_domaine(): void
    {
        foreach (self::MODELS as $class) {
            $this->assertTrue(class_exists($class), $class);
            $this->assertFileDoesNotExist(app_path('Models/'.class_basename($class).'.php'));
        }
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('driver', (new Driver)->getMorphClass());
        $this->assertSame('driver_contract', (new DriverContract)->getMorphClass());
        $this->assertSame('leave_request', (new LeaveRequest)->getMorphClass());
    }

    public function test_les_fabriques_suivent(): void
    {
        foreach (self::MODELS as $class) {
            $this->assertInstanceOf($class, $class::factory()->create());
        }
    }
}
