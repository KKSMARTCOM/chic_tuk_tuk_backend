<?php

namespace Tests\Feature\Fleet;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Fleet\Application\Journal\FleetJournal;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Les traces de Fleet, sorties du journal commun, écrivent les mêmes phrases (2026-12). */
class FleetJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_de_fleet_ecrit_les_memes_phrases(): void
    {
        app(FleetJournal::class)->vehicleDeleted('6f1c9a3e-0000-4000-8000-000000000001', '2FJ0000RB');

        $line = Activity::query()->where('event', ActivityEvent::VehicleDeleted->value)->sole();
        $this->assertSame('a supprimé le véhicule 2FJ0000RB', $line->description);
        $this->assertSame('2FJ0000RB', $line->properties['vehicle_number']);
    }

    public function test_l_objectif_atteint_s_ecrit_au_nom_du_systeme(): void
    {
        $contract = VehicleContract::factory()->forVehicle(Vehicle::factory()->create(['vehicle_number' => 'T-0042']))->create();

        app(FleetJournal::class)->vehicleContractTargetReached($contract, 'revenue', '2026-11');

        $line = Activity::query()->where('event', ActivityEvent::VehicleContractTargetReached->value)->sole();
        $this->assertStringStartsWith('le revenu total de T-0042 est atteint (fiche de ', $line->description);
        $this->assertSame('Système', $line->properties['actor']);
        $this->assertSame('2026-11', $line->properties['month']);
    }
}
