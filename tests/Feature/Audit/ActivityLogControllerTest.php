<?php

namespace Tests\Feature\Audit;

use App\Domains\Audit\Application\Data\ActivityLogPageData;
use App\Domains\Audit\Presentation\Api\V1\Admin\ActivityLogController;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Shared\Http\GuardsInternalFailures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Le contrôleur du journal, par la garde partagée et sa `Data` déclarée (2026-12). */
class ActivityLogControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_declare_sa_data(): void
    {
        $this->assertSame(ActivityLogPageData::class, (new \ReflectionMethod(ActivityLogController::class, 'index'))->getReturnType()?->getName());
    }

    public function test_un_tri_hors_liste_reste_un_400(): void
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        $user->givePermissionTo(Permission::findOrCreate('view-activity-log', 'web'));
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/admin/activity-log?sort=inconnu')
            ->assertStatus(400)
            ->assertJsonPath('code', 'INVALID_LIST_QUERY');
    }

    public function test_la_panne_passe_par_la_garde_partagee(): void
    {
        $this->assertContains(GuardsInternalFailures::class, class_uses(ActivityLogController::class));
        $source = (string) file_get_contents((new \ReflectionClass(ActivityLogController::class))->getFileName());
        $this->assertStringNotContainsString('try {', $source);
        $this->assertStringNotContainsString('response()->json', $source);
    }
}
