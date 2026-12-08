<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Actions\DownloadOwnerStatementPdf;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Fleet\Domain\Models\Vehicle;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Le PDF d'une fiche, téléchargé par son propriétaire : trois fois, sous sa seule portée (2026-12). */
class DownloadOwnerStatementPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['remuneration.owner_visible' => true, 'remuneration.owner_download_limit' => 3]);
        $this->owner = User::factory()->profil(Profil::Owner)->create();
    }

    public function test_le_troisieme_telechargement_passe_et_le_quatrieme_est_refuse(): void
    {
        $statement = $this->statement($this->owner, 'email');
        $download = app(DownloadOwnerStatementPdf::class);

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame('%PDF-1.4 fiche', $download($this->owner->id, $statement->id)->bytes);
        }
        $this->assertSame(3, $statement->refresh()->owner_download_count);

        $this->assertRefused(fn () => $download($this->owner->id, $statement->id),
            'Limite de téléchargement atteinte — la fiche vous a été envoyée par e-mail.');

        $paper = $this->statement($this->owner, 'none', 3);
        $this->assertRefused(fn () => $download($this->owner->id, $paper->id), 'Limite de téléchargement atteinte.');
    }

    public function test_la_fiche_d_un_autre_proprietaire_est_introuvable(): void
    {
        $foreign = $this->statement(User::factory()->profil(Profil::Owner)->create(), 'email');

        try {
            app(DownloadOwnerStatementPdf::class)($this->owner->id, $foreign->id);
            $this->fail('la fiche d\'autrui ne se télécharge pas');
        } catch (ModelNotFoundException) {
            $this->assertSame(0, $foreign->refresh()->owner_download_count);
        }
    }

    private function assertRefused(callable $call, string $message): void
    {
        try {
            $call();
            $this->fail('le téléchargement au-delà de la limite est refusé');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->status);
            $this->assertSame('STATEMENT_DOWNLOAD_LIMIT', $e->errorCode);
            $this->assertSame($message, $e->getMessage());
        }
    }

    private function statement(User $owner, string $delivery, int $downloads = 0): RemunerationStatement
    {
        static $n = 0;
        $n++;
        $vehicle = Vehicle::factory()->create(['owner_id' => $owner->id]);
        $contract = VehicleContract::factory()->create(['vehicle_id' => $vehicle->id, 'owner_id' => $owner->id]);
        $path = "statements/2026/FR-2026-10-00{$n}.pdf";
        Storage::disk('local')->put($path, '%PDF-1.4 fiche');

        return RemunerationStatement::factory()->for($contract, 'contract')->create([
            'month' => '2026-10-01', 'status' => 'validated', 'number' => "FR-2026-10-00{$n}",
            'pdf_path' => $path, 'delivery' => $delivery, 'owner_download_count' => $downloads,
        ]);
    }
}
