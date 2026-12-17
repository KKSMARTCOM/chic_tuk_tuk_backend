<?php

namespace Tests\Unit\Booking;

use App\Domains\Booking\Domain\Enums\WeekDays;
use App\Domains\Booking\Domain\Rules\CirculationDays;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** Les jours de circulation d'un abonnement, choisis un par un (2026-12-17). */
class CirculationDaysTest extends TestCase
{
    public function test_une_liste_est_rangee_du_lundi_au_dimanche_sans_doublon(): void
    {
        $this->assertSame([1, 2, 4, 6, 0], CirculationDays::from([0, 4, 2, 1, 6, 4])->days());
    }

    public function test_un_code_donne_les_jours_de_son_raccourci(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 0], CirculationDays::from('lun_dim')->days());
    }

    public function test_rien_ou_un_code_inconnu_ne_donne_rien(): void
    {
        $this->assertNull(CirculationDays::from(null));
        $this->assertNull(CirculationDays::from([]));
        $this->assertNull(CirculationDays::from('inconnu'));
    }

    public function test_un_jour_hors_de_la_semaine_est_refuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CirculationDays::from([1, 7]);
    }

    public function test_le_raccourci_et_le_libelle(): void
    {
        $this->assertSame(WeekDays::LunVen, CirculationDays::from([5, 4, 3, 2, 1])->preset());
        $this->assertSame('Lun → Ven (5j/7)', CirculationDays::from([1, 2, 3, 4, 5])->label());
        $this->assertNull(CirculationDays::from([1, 2, 4, 5])->preset());
        $this->assertSame('Lun, Mar, Jeu, Ven (4j/7)', CirculationDays::from([1, 2, 4, 5])->label());
        $this->assertSame('Dim (1j/7)', CirculationDays::from([0])->label());
    }

    public function test_les_noms_pour_le_message_d_erreur(): void
    {
        $this->assertSame('lundi, mardi, jeudi ou vendredi', CirculationDays::from([1, 2, 4, 5])->names());
        $this->assertSame('lundi', CirculationDays::from([1])->names());
        $this->assertSame('samedi ou dimanche', CirculationDays::from([6, 0])->names());
    }

    public function test_contient_suit_le_jour_de_la_semaine(): void
    {
        $days = CirculationDays::from([1, 2, 4, 5]);
        $this->assertTrue($days->contains(Carbon::parse('2026-12-21')));  // lundi
        $this->assertFalse($days->contains(Carbon::parse('2026-12-23'))); // mercredi
    }

    public function test_tous_les_jours_et_l_egalite(): void
    {
        $this->assertSame([1, 2, 3, 4, 5, 6, 0], CirculationDays::everyDay()->days());
        $this->assertTrue(CirculationDays::from([5, 1])->equals(CirculationDays::from([1, 5])));
        $this->assertFalse(CirculationDays::from([1])->equals(CirculationDays::from([1, 2])));
    }
}
