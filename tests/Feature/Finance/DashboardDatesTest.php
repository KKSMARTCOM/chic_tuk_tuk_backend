<?php

namespace Tests\Feature\Finance;

use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Booking\Domain\Rules\CompletionDate;
use App\Domains\Finance\Application\Actions\FindFirstActivityDay;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Rules\CollectionDate;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Workforce\Domain\Models\Driver;
use App\Shared\Http\RequestedPeriod;
use App\Shared\Support\Period;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Les dates que lisent les blocs du tableau de bord : encaissement, fin d'une course, premier jour. */
class DashboardDatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-28 10:00:00');
    }

    /** @return array<string, array{string, ?string, string}> */
    public static function encaissements(): array
    {
        return [
            'dû avant octobre : au jour dû' => ['2026-09-30', '2026-10-02', '2026-09-30'],
            'dû en octobre : au jour encaissé' => ['2026-10-01', '2026-10-05', '2026-10-05'],
            'dû en octobre, encaissement absent : au jour dû' => ['2026-10-01', null, '2026-10-01'],
        ];
    }

    #[DataProvider('encaissements')]
    public function test_un_paiement_compte_a_sa_date_d_encaissement(string $due, ?string $collected, string $expected): void
    {
        $payment = Payment::factory()->onDay($due)->create();
        Payment::query()->whereKey($payment->id)->update(['collected_on' => $collected]);

        $this->assertSame($expected, Payment::query()->selectRaw(CollectionDate::sql().' as day')->value('day'));
    }

    public function test_une_course_finie_apres_minuit_au_benin_compte_le_lendemain(): void
    {
        Booking::factory()->completed(Driver::factory()->create())
            ->create(['pickup_date' => '2026-11-30', 'completed_at' => '2026-11-30 23:30:00']);

        $this->assertSame('2026-12-01', Booking::query()->selectRaw(CompletionDate::sql().' as day')->value('day'));
    }

    public function test_une_course_sans_heure_de_fin_compte_au_jour_de_depart(): void
    {
        Booking::factory()->completed(Driver::factory()->create())
            ->create(['pickup_date' => '2026-08-14', 'completed_at' => null]);

        $this->assertSame('2026-08-14', Booking::query()->selectRaw(CompletionDate::sql().' as day')->value('day'));
    }

    public function test_la_premiere_date_est_la_plus_ancienne(): void
    {
        VehicleContract::factory()->create(['start_date' => '2026-07-01']);
        VehicleContract::factory()->create(['start_date' => '2026-01-01', 'status' => 'cancelled']);
        $this->assertSame('2026-07-01', $this->firstDay());

        Booking::factory()->create(['pickup_date' => '2026-02-01']);
        Booking::factory()->completed(Driver::factory()->create())->create(['pickup_date' => '2026-06-10', 'completed_at' => '2026-06-10 09:00:00']);
        $this->assertSame('2026-06-10', $this->firstDay());
    }

    public function test_un_paiement_ou_un_versement_plus_ancien_recule_la_premiere_date(): void
    {
        $contract = VehicleContract::factory()->create(['start_date' => '2026-07-01']);
        Payment::factory()->onDay('2026-06-20')->status('cancelled')->create(['vehicle_contract_id' => $contract->id]);
        $this->assertSame('2026-07-01', $this->firstDay());

        Payment::factory()->onDay('2026-06-25')->create(['vehicle_contract_id' => $contract->id]);
        $this->assertSame('2026-06-25', $this->firstDay());

        OwnerDisbursement::create(['vehicle_contract_id' => $contract->id, 'paid_on' => '2026-06-22', 'amount' => 1000, 'method' => 'mobile_money', 'status' => 'recorded']);
        $this->assertSame('2026-06-22', $this->firstDay());
    }

    public function test_une_base_vide_commence_aujourd_hui(): void
    {
        $this->assertSame('2026-12-28', $this->firstDay());
    }

    public function test_sans_dates_la_periode_va_du_premier_jour_a_aujourd_hui(): void
    {
        $period = $this->requested('');

        $this->assertSame(['2026-05-04', '2026-12-28'], [$period->from, $period->to]);
    }

    public function test_une_fin_dans_le_futur_est_ramenee_a_aujourd_hui(): void
    {
        $period = $this->requested('from=2026-12-01&to=2026-12-31');

        $this->assertSame(['2026-12-01', '2026-12-28'], [$period->from, $period->to]);
    }

    public function test_un_appareil_en_avance_d_un_jour_lit_aujourd_hui(): void
    {
        Carbon::setTestNow('2026-12-31 10:00:00');
        $period = $this->requested('from=2027-01-01&to=2027-01-01');

        $this->assertSame(['2026-12-31', '2026-12-31'], [$period->from, $period->to]);
    }

    /** @return array<string, array{string}> */
    public static function periodesRefusees(): array
    {
        return [
            'à l\'envers' => ['from=2026-12-10&to=2026-12-01'],
            'à l\'envers dans le futur' => ['from=2027-01-05&to=2027-01-03'],
            'date mal écrite' => ['from=10/12/2026'],
            'liste au lieu d\'une date' => ['from[]=2026-12-10'],
            'plus de dix ans' => ['from=2010-01-01'],
        ];
    }

    #[DataProvider('periodesRefusees')]
    public function test_une_periode_impossible_est_refusee(string $query): void
    {
        $this->expectException(ValidationException::class);
        $this->requested($query);
    }

    private function firstDay(): string
    {
        return app(FindFirstActivityDay::class)();
    }

    private function requested(string $query): Period
    {
        return RequestedPeriod::from(Request::create('/?'.$query), fn () => '2026-05-04');
    }
}
