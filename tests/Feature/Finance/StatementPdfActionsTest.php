<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Actions\RegenerateRemunerationStatementPdf;
use App\Domains\Finance\Application\Actions\RenderRemunerationStatementPdf;
use App\Domains\Finance\Application\Actions\ValidateRemunerationStatement;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Le PDF d'une fiche, rendu ou régénéré par ses actions (2026-12). */
class StatementPdfActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 08:00:00');
        config(['remuneration.first_month' => '2026-10']);
        Queue::fake();
        Storage::fake('local');
    }

    public function test_un_brouillon_rend_un_pdf_sans_numero(): void
    {
        $draft = RemunerationStatement::factory()->for($this->contract(), 'contract')->create(['month' => '2026-10-01']);

        $file = app(RenderRemunerationStatementPdf::class)($draft->id);

        $this->assertNull($file->number);
        $this->assertStringStartsWith('%PDF', $file->bytes);
    }

    public function test_un_pdf_efface_est_un_410(): void
    {
        $statement = $this->validated();
        $statement->update(['pdf_purged_at' => now()]);

        try {
            app(RenderRemunerationStatementPdf::class)($statement->id);
            $this->fail('un PDF effacé ne se rend pas');
        } catch (ApiException $e) {
            $this->assertSame(410, $e->status);
            $this->assertSame('STATEMENT_PDF_EXPIRED', $e->errorCode);
        }
    }

    public function test_la_regeneration_ne_touche_pas_le_compteur(): void
    {
        $statement = $this->validated();
        $statement->update(['owner_download_count' => 2, 'pdf_purged_at' => now(), 'pdf_path' => null]);

        app(RegenerateRemunerationStatementPdf::class)($statement->id);

        $statement->refresh();
        $this->assertNull($statement->pdf_purged_at);
        $this->assertSame("statements/2026/{$statement->number}.pdf", $statement->pdf_path);
        Storage::disk('local')->assertExists($statement->pdf_path);
        $this->assertSame(2, $statement->owner_download_count);
    }

    private function contract(): VehicleContract
    {
        return VehicleContract::factory()->create(['start_date' => '2026-10-01', 'daily_amount' => 0, 'daily_tax' => 0]);
    }

    private function validated(): RemunerationStatement
    {
        $draft = RemunerationStatement::factory()->for($this->contract(), 'contract')->create(['month' => '2026-10-01']);
        $admin = User::factory()->profil(Profil::Admin)->create();

        return app(ValidateRemunerationStatement::class)($draft, $admin, null, false)->refresh();
    }
}
