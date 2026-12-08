<?php

namespace Tests\Feature\Fleet;

use App\Domains\Fleet\Application\Actions\FindOwnedVehicle;
use App\Domains\Fleet\Application\Actions\FindOwnerPreparationProof;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** La règle de propriété de l'espace propriétaire : tout ce qui n'est pas à lui est introuvable (404). */
class FindOwnedVehicleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->profil(Profil::Owner)->create();
    }

    public function test_le_vehicule_d_un_autre_proprietaire_est_introuvable(): void
    {
        $foreign = Vehicle::factory()->create();

        $this->expectException(ModelNotFoundException::class);
        app(FindOwnedVehicle::class)($this->owner->id, $foreign->id);
    }

    public function test_la_preuve_apres_la_mise_en_service_est_introuvable(): void
    {
        [$vehicle, $step] = $this->stepWithProof();
        $step->vehicleContract->update(['status' => 'active', 'start_date' => '2026-12-01']);

        $this->expectException(ModelNotFoundException::class);
        app(FindOwnerPreparationProof::class)($this->owner->id, $vehicle->id, $step->id);
    }

    public function test_une_preuve_dont_le_fichier_manque_est_introuvable(): void
    {
        [$vehicle, $step] = $this->stepWithProof();
        Storage::disk('local')->delete($step->proof_path);

        $this->expectException(ModelNotFoundException::class);
        app(FindOwnerPreparationProof::class)($this->owner->id, $vehicle->id, $step->id);
    }

    public function test_la_preuve_d_un_vehicule_en_preparation_est_rendue(): void
    {
        [$vehicle, $step] = $this->stepWithProof();

        $this->assertTrue($step->is(app(FindOwnerPreparationProof::class)($this->owner->id, $vehicle->id, $step->id)));
    }

    /** @return array{0: Vehicle, 1: VehicleContractPreparationStep} */
    private function stepWithProof(): array
    {
        $vehicle = Vehicle::factory()->create(['owner_id' => $this->owner->id]);
        $contract = VehicleContract::factory()->forVehicle($vehicle)->create(['status' => 'pending', 'start_date' => null]);
        Storage::disk('local')->put("preparation/{$contract->id}/preuve.pdf", '%PDF-1.4');
        $step = VehicleContractPreparationStep::factory()->done('2026-12-01')->create([
            'vehicle_contract_id' => $contract->id, 'proof_path' => "preparation/{$contract->id}/preuve.pdf",
        ]);

        return [$vehicle, $step];
    }
}
