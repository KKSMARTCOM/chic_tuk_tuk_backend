<?php

namespace Tests\Feature\Finance;

use App\Domains\Finance\Application\Mail\DisbursementMail;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les modèles de Finance vivent dans leur domaine, sous les mêmes alias stockés (2026-12). */
class FinanceModelsPlacementTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_modeles_de_finance_vivent_dans_leur_domaine(): void
    {
        foreach ([Payment::class, Commission::class, RemunerationStatement::class, OwnerDisbursement::class] as $class) {
            $this->assertTrue(class_exists($class), $class);
            $this->assertFileDoesNotExist(app_path('Models/'.class_basename($class).'.php'));
        }
    }

    public function test_les_alias_stockes_ne_changent_pas(): void
    {
        $this->assertSame('payment', (new Payment)->getMorphClass());
        $this->assertSame('commission', (new Commission)->getMorphClass());
        $this->assertSame('remuneration_statement', (new RemunerationStatement)->getMorphClass());
        $this->assertSame('owner_disbursement', (new OwnerDisbursement)->getMorphClass());
    }

    public function test_les_fabriques_suivent(): void
    {
        $this->assertInstanceOf(Payment::class, Payment::factory()->create());
        $this->assertInstanceOf(RemunerationStatement::class, RemunerationStatement::factory()->create());
    }

    /** Un e-mail de versement en file porte le versement sous son nom de classe. */
    public function test_un_versement_en_file_porte_sa_nouvelle_classe(): void
    {
        $statement = RemunerationStatement::factory()->create();
        $disbursement = OwnerDisbursement::create([
            'vehicle_contract_id' => $statement->vehicle_contract_id, 'paid_on' => '2026-11-10',
            'amount' => 1000, 'method' => 'mobile_money', 'status' => 'recorded',
        ]);

        $payload = serialize(new DisbursementMail($disbursement));

        $this->assertStringContainsString(OwnerDisbursement::class, $payload);
        $this->assertStringNotContainsString('App\\Models\\', $payload);
    }
}
