<?php

namespace Tests\Feature\Booking\Characterization;

use App\Domains\Booking\Application\Actions\CompleteBooking;
use App\Domains\Booking\Domain\Models\Booking;
use App\Domains\Finance\Domain\Models\Commission;
use App\Domains\Workforce\Domain\Models\Driver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteBookingTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_commission_vaut_15_pourcent_arrondis_aux_50_fcfa_superieurs(): void
    {
        // La formule exacte du code :
        //   (int) ceil((($base * 15) / 100) / 50) * 50
        // Sur 5000 : 750 pile. Le cas intéressant est celui qui ne tombe pas juste.
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->inProgress($driver)->create(['base_price' => 5300]);

        app(CompleteBooking::class)($booking->id, $driver->id);

        $booking->refresh();
        // 5300 × 15 % = 795 → arrondi aux 50 supérieurs = 800.
        $this->assertSame(800.0, (float) $booking->commission);
        $this->assertSame(4500.0, (float) $booking->driver_earning);
        $this->assertSame('completed', $booking->status);
        $this->assertNotNull($booking->completed_at);
    }

    public function test_une_commission_qui_tombe_juste_n_est_pas_arrondie_au_cran_suivant(): void
    {
        // ceil() sur une valeur entière ne doit PAS ajouter 50. Ce test discrimine une
        // erreur de +50 systématique, que le cas précédent laisserait passer.
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->inProgress($driver)->create(['base_price' => 5000]);

        app(CompleteBooking::class)($booking->id, $driver->id);

        $this->assertSame(750.0, (float) $booking->fresh()->commission);
    }

    public function test_le_compteur_de_courses_de_l_agent_est_incremente(): void
    {
        $driver = Driver::factory()->create(['total_trips' => 7]);
        $booking = Booking::factory()->inProgress($driver)->create();

        app(CompleteBooking::class)($booking->id, $driver->id);

        $this->assertSame(8, $driver->fresh()->total_trips);
    }

    public function test_une_ligne_de_commission_est_creee(): void
    {
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->inProgress($driver)->create(['base_price' => 5000]);

        app(CompleteBooking::class)($booking->id, $driver->id);

        $commission = Commission::where('booking_id', $booking->id)->first();
        $this->assertNotNull($commission);
        $this->assertSame($driver->id, $commission->driver_id);
        $this->assertSame(750.0, (float) $commission->amount);
        $this->assertSame('active', $commission->status);
    }

    /**
     * Option A (2026-12-04) : une course d'abonnement entre dans le revenu d'abonnement de
     * l'agent pour son `driver_earning`, prix MOINS commission. Une ligne de commission en
     * plus retiendrait la commission une seconde fois.
     */
    public function test_le_jour_un_d_un_abonnement_ne_cree_pas_de_ligne_de_commission(): void
    {
        $driver = Driver::factory()->create();
        $parent = Booking::factory()->subscriptionParent()->inProgress($driver)->create(['base_price' => 5000]);

        app(CompleteBooking::class)($parent->id, $driver->id);

        $this->assertSame(0, Commission::where('booking_id', $parent->id)->count());
        $parent->refresh();
        $this->assertSame(750.0, (float) $parent->commission);
        $this->assertSame(4250.0, (float) $parent->driver_earning);
    }

    public function test_une_course_enfant_d_abonnement_ne_cree_pas_de_ligne_de_commission(): void
    {
        $driver = Driver::factory()->create();
        $parent = Booking::factory()->subscriptionParent()->completed($driver)->create();
        $child = Booking::factory()->subscriptionChild($parent)->inProgress($driver)->create(['base_price' => 5000]);

        app(CompleteBooking::class)($child->id, $driver->id);

        $this->assertSame(0, Commission::where('booking_id', $child->id)->count());
        $child->refresh();
        $this->assertSame(750.0, (float) $child->commission);
        $this->assertSame(4250.0, (float) $child->driver_earning);
    }

    public function test_le_retour_d_une_course_simple_garde_sa_ligne_de_commission(): void
    {
        // Un retour simple a aussi un parent, mais non récurrent : ce n'est pas un abonnement.
        $driver = Driver::factory()->create();
        $aller = Booking::factory()->roundTrip()->completed($driver)->create();
        $retour = Booking::factory()->returnOf($aller)->inProgress($driver)->create(['base_price' => 5000]);

        app(CompleteBooking::class)($retour->id, $driver->id);

        $this->assertSame(1, Commission::where('booking_id', $retour->id)->where('status', 'active')->count());
    }

    public function test_une_course_non_demarree_ne_peut_pas_etre_terminee(): void
    {
        $driver = Driver::factory()->create();
        $booking = Booking::factory()->confirmed($driver)->create();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Finalisation non autorisée.');

        app(CompleteBooking::class)($booking->id, $driver->id);
    }

    public function test_la_course_d_un_autre_agent_ne_peut_pas_etre_terminee(): void
    {
        $proprietaire = Driver::factory()->create();
        $autre = Driver::factory()->create();
        $booking = Booking::factory()->inProgress($proprietaire)->create();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Finalisation non autorisée.');

        app(CompleteBooking::class)($booking->id, $autre->id);
    }
}
