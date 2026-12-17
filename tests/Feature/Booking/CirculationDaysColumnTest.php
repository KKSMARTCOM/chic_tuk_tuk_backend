<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Booking\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * La liste des jours de circulation (`bookings.circulation_days`, 2026-12-17) et son accord
 * avec l'ancien code `week_days`, gardé le temps que les fronts lisent la liste.
 */
class CirculationDaysColumnTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    private function insertRaw(?string $weekDays): string
    {
        $id = (string) Str::uuid();
        DB::table('bookings')->insert([
            'id' => $id,
            'booking_number' => 'CTT-'.strtoupper(Str::random(8)),
            'status' => 'confirmed',
            'base_price' => 1000,
            'total_price' => 3000,
            'pickup_date' => '2026-09-28',
            'pickup_time' => '08:00:00',
            'from_location' => 'Cotonou',
            'to_location' => 'Calavi',
            'from_lat' => 6.36, 'from_lng' => 2.42, 'to_lat' => 6.45, 'to_lng' => 2.35,
            'distance' => 10,
            'phone' => '97000000',
            'days' => 3,
            'remaining_days' => 3,
            'week_days' => $weekDays,
            'circulation_days' => null,
            'trip_type' => 'go',
            'is_recurring' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_la_reprise_remplit_la_liste_depuis_le_code(): void
    {
        $withCode = $this->insertRaw('lun_sam');
        $withoutCode = $this->insertRaw(null);

        (require database_path('migrations/2026_12_17_100000_add_circulation_days_to_bookings_table.php'))->backfill();

        $this->assertSame([1, 2, 3, 4, 5, 6], json_decode(DB::table('bookings')->where('id', $withCode)->value('circulation_days'), true));
        $this->assertNull(DB::table('bookings')->where('id', $withoutCode)->value('circulation_days'));
    }

    public function test_une_liste_a_la_carte_vide_le_code(): void
    {
        $booking = $this->makeParent(['circulation_days' => [5, 4, 2, 1]])->fresh();

        $this->assertSame([1, 2, 4, 5], $booking->circulation_days);
        $this->assertNull($booking->week_days);
    }

    public function test_une_liste_de_raccourci_donne_son_code(): void
    {
        $booking = $this->makeParent(['circulation_days' => [1, 2, 3, 4, 5]])->fresh();

        $this->assertSame('lun_ven', $booking->week_days);
    }

    public function test_un_code_seul_donne_sa_liste(): void
    {
        $booking = $this->makeParent(['week_days' => 'lun_ven'])->fresh();

        $this->assertSame([1, 2, 3, 4, 5], $booking->circulation_days);
    }

    public function test_un_abonnement_connu_par_son_seul_code_garde_ses_jours(): void
    {
        $booking = Booking::find($this->insertRaw('lun_ven'));

        $this->assertNull($booking->circulation_days);
        $this->assertSame([1, 2, 3, 4, 5], $booking->circulation()->days());
    }

    public function test_sans_rien_l_abonnement_circule_tous_les_jours(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 0], Booking::find($this->insertRaw(null))->circulation()->days());
    }
}
