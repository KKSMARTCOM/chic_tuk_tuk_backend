<?php

namespace Tests\Feature\Fleet;

use App\Domains\Fleet\Application\Actions\ListInternalAssignmentCandidates;
use App\Domains\Fleet\Application\Data\InternalAssignmentCandidateData;
use App\Domains\Fleet\Domain\Models\InternalAssignment;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les agents qu'on peut affecter en interne : actifs, sans contrat ni affectation en cours. */
class ListInternalAssignmentCandidatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_seuls_les_agents_libres_sont_proposes_tries_par_nom(): void
    {
        $this->driver('zoé Libre');
        $this->driver('Ali Libre');
        DriverContract::factory()->create(['driver_id' => $this->driver('Bruno Sous Contrat')->id, 'status' => 'active']);
        InternalAssignment::factory()->create(['driver_id' => $this->driver('Carla Affectée')->id]);
        $this->driver('Denis Inactif', active: false);

        $candidates = app(ListInternalAssignmentCandidates::class)();

        $this->assertContainsOnlyInstancesOf(InternalAssignmentCandidateData::class, $candidates);
        $this->assertSame(['Ali Libre', 'zoé Libre'], array_map(fn ($c) => $c->name, $candidates));
    }

    private function driver(string $name, bool $active = true): Driver
    {
        $user = User::factory()->profil(Profil::Driver)->create(['name' => $name, 'is_active' => $active]);

        return Driver::factory()->create(['user_id' => $user->id]);
    }
}
