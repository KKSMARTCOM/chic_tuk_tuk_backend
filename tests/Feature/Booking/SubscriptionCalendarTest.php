<?php

namespace Tests\Feature\Booking;

use App\Domains\Booking\Domain\Rules\CirculationDays;
use App\Domains\Booking\Domain\Rules\SubscriptionCalendar;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Le calendrier d'un abonnement : les deux fonctions globales de l'ancien
 * `app/Helpers/utils.php`, déplacées mot pour mot (2026-12).
 */
class SubscriptionCalendarTest extends TestCase
{
    public function test_la_date_de_fin_compte_les_jours_de_circulation(): void
    {
        // Lundi 7 décembre 2026.
        $this->assertSame('2026-12-11', SubscriptionCalendar::endDate('2026-12-07', 5, 'lun_ven')->toDateString());
        $this->assertSame('2026-12-14', SubscriptionCalendar::endDate('2026-12-07', 6, 'lun_ven')->toDateString());
        $this->assertSame('2026-12-13', SubscriptionCalendar::endDate('2026-12-07', 7, 'lun_dim')->toDateString());
    }

    public function test_un_depart_hors_des_jours_choisis_est_refuse(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('La date de départ choisie ne correspond pas aux jours de circulation sélectionnés.');

        SubscriptionCalendar::endDate('2026-12-12', 3, 'lun_ven'); // un samedi
    }

    public function test_le_prochain_jour_saute_le_week_end(): void
    {
        $this->assertSame('2026-12-14', SubscriptionCalendar::nextAllowedDay(Carbon::parse('2026-12-11'), 'lun_ven')->toDateString());
        $this->assertSame('2026-12-12', SubscriptionCalendar::nextAllowedDay(Carbon::parse('2026-12-11'), 'lun_sam')->toDateString());
    }

    public function test_un_motif_inconnu_vaut_tous_les_jours(): void
    {
        $this->assertSame('2026-12-12', SubscriptionCalendar::nextAllowedDay(Carbon::parse('2026-12-11'), 'inconnu')->toDateString());
        $this->assertSame('2026-12-09', SubscriptionCalendar::endDate('2026-12-07', 3, 'inconnu')->toDateString());
    }

    public function test_des_jours_non_successifs_sautent_le_mercredi(): void
    {
        $days = CirculationDays::from([1, 2, 4, 5]);
        // Lundi 21 décembre 2026, 6 journées : 21, 22, 24, 25, 28, 29.
        $this->assertSame('2026-12-29', SubscriptionCalendar::endDate('2026-12-21', 6, $days)->toDateString());
        $this->assertSame('2026-12-24', SubscriptionCalendar::nextAllowedDay(Carbon::parse('2026-12-22'), $days)->toDateString());
    }

    public function test_un_seul_jour_par_semaine(): void
    {
        $this->assertSame('2027-01-04', SubscriptionCalendar::endDate('2026-12-21', 3, CirculationDays::from([1]))->toDateString());
    }
}
