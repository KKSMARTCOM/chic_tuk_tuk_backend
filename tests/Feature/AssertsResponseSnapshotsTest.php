<?php

namespace Tests\Feature;

use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le garde-fou des instantanés lui-même (revue finale de Booking, 2026-12-06).
 */
class AssertsResponseSnapshotsTest extends TestCase
{
    use AssertsResponseSnapshots;

    private bool $keepShape = false;

    protected function keepDateShape(): bool
    {
        return $this->keepShape;
    }

    /** Un instantané absent échoue : écrit en silence, il se comparait à lui-même. */
    public function test_un_instantane_absent_echoue_hors_mise_a_jour(): void
    {
        $file = base_path('tests/Fixtures/snapshot-guard/absent.json');
        @unlink($file);

        try {
            $this->snapshot('snapshot-guard', 'absent', TestResponse::fromBaseResponse(new JsonResponse(['a' => 1])));
            $this->fail('un instantané absent aurait dû faire échouer le test');
        } catch (AssertionFailedError $e) {
            $this->assertStringContainsString('absent', $e->getMessage());
        } finally {
            $this->assertFileDoesNotExist($file);
            @rmdir(dirname($file));
        }
    }

    /** Avec la forme des dates gardée, un décalage ajouté change l'instantané. */
    public function test_la_forme_des_dates_est_gardee_sur_demande(): void
    {
        $this->keepShape = true;

        $this->assertSame(['at' => '9999-99-99T99:99:99'], $this->normalizeSnapshot(['at' => '2026-12-07T21:00:00']));
        $this->assertSame(['at' => '9999-99-99T99:99:99+99:99'], $this->normalizeSnapshot(['at' => '2026-12-07T21:00:00+01:00']));

        $this->keepShape = false;
        $this->assertSame(['at' => '<date>'], $this->normalizeSnapshot(['at' => '2026-12-07T21:00:00+01:00']));
    }
}
