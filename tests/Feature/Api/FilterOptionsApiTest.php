<?php

namespace Tests\Feature\Api;

use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Domains\Workforce\Domain\Models\DriverContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsInAdmins;
use Tests\TestCase;

/** Les menus « Agent » et « Propriétaire » des listes : un nom, un repère, rien de plus. */
class FilterOptionsApiTest extends TestCase
{
    use RefreshDatabase, SignsInAdmins;

    private const DRIVERS = '/admin/filter-options/drivers';

    private const OWNERS = '/admin/filter-options/owners';

    public function test_les_agents_par_nom_avec_leur_vehicule_ou_leur_compte_inactif(): void
    {
        $vehicle = Vehicle::factory()->create(['vehicle_number' => 'T-0001']);
        $active = $this->driver('Élodie Zinsou');
        DriverContract::factory()->create(['driver_id' => $active->id, 'vehicle_id' => $vehicle->id, 'status' => 'active']);
        $this->driver('eric Bossou');
        $this->driver('Ancien Agent', false);

        $options = $this->getAs($this->adminToken(['view-payments']), self::DRIVERS)->assertOk()->json('options');

        $this->assertSame([['Ancien Agent', 'Compte inactif'], ['Élodie Zinsou', 'T-0001'], ['eric Bossou', null]], array_map(fn (array $o) => [$o['label'], $o['hint']], $options));
        $this->assertSame($active->id, $options[1]['id']);
        $this->assertSame(['id', 'label', 'hint'], array_keys($options[0]));
    }

    /** Qui ne lit que les réservations ou les commissions n'y voit ni les véhicules ni les comptes. */
    public function test_le_repere_d_un_agent_demande_de_voir_les_agents_ou_les_paiements(): void
    {
        $this->driver('Ancien Agent', false);
        $hint = fn (string $permission) => $this->getAs($this->adminToken([$permission]), self::DRIVERS)->assertOk()->json('options.0.hint');

        $this->assertSame(['Compte inactif', 'Compte inactif'], [$hint('view-drivers'), $hint('view-payments')]);
        $this->assertSame([null, null], [$hint('view-bookings'), $hint('view-commissions')]);
    }

    public function test_les_proprietaires_par_nom(): void
    {
        $owner = User::factory()->profil(Profil::Owner)->create(['name' => 'Bruno', 'is_active' => true]);
        User::factory()->profil(Profil::Owner)->create(['name' => 'Alice', 'is_active' => false]);
        Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => 'T-0002']);
        Vehicle::factory()->create(['owner_id' => $owner->id, 'vehicle_number' => 'T-0001']);

        $options = $this->getAs($this->adminToken(['view-vehicles']), self::OWNERS)->assertOk()->json('options');

        $this->assertSame([['Alice', 'Compte inactif'], ['Bruno', 'T-0001, T-0002']], array_map(fn (array $o) => [$o['label'], $o['hint']], $options));
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function menus(): array
    {
        return [
            'agents' => [self::DRIVERS, ['view-drivers', 'view-bookings', 'view-payments', 'view-commissions']],
            'propriétaires' => [self::OWNERS, ['view-owners', 'view-vehicles']],
        ];
    }

    #[DataProvider('menus')]
    public function test_une_seule_des_permissions_suffit_et_aucune_refuse(string $path, array $permissions): void
    {
        foreach ($permissions as $permission) {
            $this->getAs($this->adminToken([$permission]), $path)->assertOk();
        }
        $this->getAs($this->adminToken(['view-dashboard']), $path)->assertForbidden();
    }

    public function test_ni_telephone_ni_e_mail(): void
    {
        $driver = $this->driver('Agent Un');
        $driver->user->update(['phone' => '+22901900000', 'email' => 'agent.un@example.test']);

        $body = $this->getAs($this->adminToken(['view-drivers']), self::DRIVERS)->assertOk()->getContent();

        $this->assertStringNotContainsString('22901900000', $body);
        $this->assertStringNotContainsString('agent.un@', $body);
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_du_volume(): void
    {
        $token = $this->adminToken(['view-drivers', 'view-owners']);
        $add = function (int $count): void {
            foreach (range(1, $count) as $i) {
                $vehicle = Vehicle::factory()->create(['owner_id' => User::factory()->profil(Profil::Owner)->create()->id]);
                DriverContract::factory()->create(['driver_id' => $this->driver("Agent {$i}")->id, 'vehicle_id' => $vehicle->id, 'status' => 'active']);
            }
        };
        $add(3);
        $before = [$this->countQueries($token, self::DRIVERS), $this->countQueries($token, self::OWNERS)];
        $add(9);

        $this->assertSame($before, [$this->countQueries($token, self::DRIVERS), $this->countQueries($token, self::OWNERS)]);
    }

    private function driver(string $name, bool $active = true): Driver
    {
        return Driver::factory()->create(['user_id' => User::factory()->profil(Profil::Driver)->create(['name' => $name, 'is_active' => $active])->id]);
    }
}
