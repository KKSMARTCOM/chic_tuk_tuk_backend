<?php

namespace Tests\Feature\Api;

use App\Shared\Http\ApiException;
use App\Shared\Http\GuardsInternalFailures;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * La garde partagée des contrôleurs (2026-12) : une panne devient un 500 {message, code},
 * journalisée une seule fois ; les refus voulus de l'API la traversent intacts.
 */
class GuardsInternalFailuresTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/api/v1/_test/guard/{case}', GuardTestController::class);
    }

    public function test_une_panne_rend_un_500_avec_son_code_et_rien_d_autre(): void
    {
        $response = $this->getJson('/api/v1/_test/guard/panne');

        $response->assertStatus(500);
        $response->assertExactJson(['message' => 'Le test a échoué.', 'code' => 'TEST_FAILED']);
        $response->assertDontSee('SQLSTATE');
    }

    public function test_une_erreur_php_est_aussi_attrapee(): void
    {
        $this->getJson('/api/v1/_test/guard/erreur-php')
            ->assertStatus(500)
            ->assertJsonPath('code', 'TEST_FAILED');
    }

    public function test_la_panne_n_est_journalisee_qu_une_fois(): void
    {
        Log::spy();

        $this->getJson('/api/v1/_test/guard/panne')->assertStatus(500);

        Log::shouldHaveReceived('error')->once();
    }

    public function test_le_contexte_remplace_l_utilisateur_dans_le_journal(): void
    {
        Log::spy();

        $this->getJson('/api/v1/_test/guard/contexte')->assertStatus(500);

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn ($message, $context) => ($context['token_prefix'] ?? null) === 'abc'
                && ! array_key_exists('user_id', $context)
                && str_starts_with($message, 'Erreur lors de le test : ')
        );
    }

    public function test_les_refus_voulus_traversent_la_garde(): void
    {
        $this->getJson('/api/v1/_test/guard/validation')->assertStatus(422);
        $this->getJson('/api/v1/_test/guard/api')->assertStatus(409)->assertJsonPath('code', 'CONFLIT');
        $this->getJson('/api/v1/_test/guard/introuvable')->assertStatus(404);
    }

    public function test_la_valeur_de_l_action_est_rendue(): void
    {
        $this->getJson('/api/v1/_test/guard/ok')->assertOk()->assertExactJson(['ok' => true]);
    }
}

final class GuardTestController
{
    use GuardsInternalFailures;

    public function __invoke(Request $request, string $case): mixed
    {
        return $this->guard($request, 'le test', 'Le test a échoué.', 'TEST_FAILED', fn () => match ($case) {
            'panne', 'contexte' => throw new \RuntimeException('SQLSTATE secret'),
            'erreur-php' => throw new \TypeError('x'),
            'validation' => throw ValidationException::withMessages(['x' => 'y']),
            'api' => throw new ApiException(409, 'CONFLIT', 'Conflit.'),
            'introuvable' => throw new ModelNotFoundException,
            default => response()->json(['ok' => true]),
        }, $case === 'contexte' ? ['token_prefix' => 'abc'] : null);
    }
}
