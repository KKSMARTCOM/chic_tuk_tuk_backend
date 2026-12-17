<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Application\Actions\CreateBooking;
use App\Domains\Booking\Application\Actions\GenerateNextSubscriptionDay;
use App\Domains\Booking\Application\Actions\RecordMissedChild;
use App\Domains\Booking\Domain\Models\Booking;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** Un abonnement sur des jours non successifs (lundi, mardi, jeudi, vendredi — 2026-12-17). */
class CirculationDaysScheduleTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Un parent lundi 21/12/2026, 6 journées, lun-mar-jeu-ven, tel que `CreateBooking` le pose. */
    private function discontinuousParent(array $overrides = []): Booking
    {
        return $this->makeParent(array_merge([
            'pickup_date' => '2026-12-21',
            'days' => 6,
            'remaining_days' => 6,
            'week_days' => null,
            'circulation_days' => [1, 2, 4, 5],
            'next_recurring_date' => '2026-12-21 01:00:00',
            'subscription_end_date' => '2026-12-29',
        ], $overrides));
    }

    /** Fait tourner la génération chaque nuit à 01:00, du 22/12 au 31/12. */
    private function runNights(): void
    {
        $generate = app(GenerateNextSubscriptionDay::class);
        for ($day = Carbon::parse('2026-12-22 01:00'); $day->lte('2026-12-31 01:00'); $day->addDay()) {
            Carbon::setTestNow($day);
            foreach (Booking::where('is_recurring', true)->pluck('id') as $id) {
                $generate($id);
            }
        }
    }

    public function test_la_generation_saute_les_jours_non_choisis(): void
    {
        $parent = $this->discontinuousParent();

        $this->runNights();

        $dates = Booking::where('parent_booking_id', $parent->id)->where('trip_type', 'go')
            ->orderBy('pickup_date')->pluck('pickup_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all();
        $this->assertSame(['2026-12-22', '2026-12-24', '2026-12-25', '2026-12-28', '2026-12-29'], $dates);
        $this->assertTrue(Booking::where('parent_booking_id', $parent->id)->get()->every(fn (Booking $child) => $child->circulation_days === [1, 2, 4, 5]));
    }

    public function test_le_rattrapage_tombe_un_jour_choisi(): void
    {
        $parent = $this->discontinuousParent([
            'circulation_days' => [1, 4],
            'remaining_days' => 1,
            'next_recurring_date' => null,
        ]);
        $lastChild = $this->makeChild($parent, ['pickup_date' => '2026-12-24', 'status' => 'pending']);

        Carbon::setTestNow('2026-12-24 20:00');
        app(RecordMissedChild::class)($lastChild->id);

        $this->assertSame('2026-12-27 01:00:00', $parent->fresh()->next_recurring_date->format('Y-m-d H:i:s'));
    }

    public function test_l_aller_retour_porte_la_meme_liste(): void
    {
        Http::fake([
            'api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]], 200),
        ]);

        $parent = app(CreateBooking::class)([
            'from_location' => 'Cotonou', 'to_location' => 'Calavi',
            'from_lat' => 6.36, 'from_lng' => 2.42, 'to_lat' => 6.45, 'to_lng' => 2.35,
            'phone' => '97000000',
            'pickup_date' => '2026-12-21', 'pickup_time' => '08:00',
            'days' => 6, 'circulation_days' => [5, 4, 2, 1],
            'round_trip' => true, 'return_time' => '17:00',
        ]);

        $this->assertSame([1, 2, 4, 5], $parent->fresh()->circulation_days);
        $this->assertSame('2026-12-29', $parent->fresh()->subscription_end_date->toDateString());
        $return = Booking::where('parent_booking_id', $parent->id)->where('trip_type', 'return')->firstOrFail();
        $this->assertSame([1, 2, 4, 5], $return->circulation_days);
    }

    public function test_un_depart_hors_des_jours_choisis_est_refuse_a_la_creation(): void
    {
        Http::fake([
            'api.heigit.org/openrouteservice/*' => Http::response(['routes' => [['summary' => ['distance' => 12_000]]]], 200),
        ]);

        $this->expectExceptionMessage('La date de départ choisie ne correspond pas aux jours de circulation sélectionnés.');

        app(CreateBooking::class)([
            'from_location' => 'Cotonou', 'to_location' => 'Calavi',
            'from_lat' => 6.36, 'from_lng' => 2.42, 'to_lat' => 6.45, 'to_lng' => 2.35,
            'phone' => '97000000',
            'pickup_date' => '2026-12-23', 'pickup_time' => '08:00', // un mercredi
            'days' => 6, 'circulation_days' => [1, 2, 4, 5],
        ]);
    }
}
