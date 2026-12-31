<?php

namespace Tests\Unit\Booking;

use App\Domains\Booking\Domain\Rules\Neighborhoods;
use App\Domains\Booking\Domain\Rules\PlaceText;
use PHPUnit\Framework\TestCase;

/** Le quartier d'une position, parmi une liste fixe. */
class NeighborhoodsTest extends TestCase
{
    public function test_une_position_revient_au_quartier_le_plus_proche(): void
    {
        $this->assertSame('Menontin', Neighborhoods::nearest(6.3885, 2.3740));
        // Entre Ganhi et Xwlacodji, distants de moins de 200 m.
        $this->assertSame('Ganhi', Neighborhoods::nearest(6.35470, 2.43812));
        $this->assertSame('Xwlacodji', Neighborhoods::nearest(6.35320, 2.43850));
    }

    public function test_trop_loin_de_tout_quartier_il_n_y_en_a_pas(): void
    {
        $this->assertNull(Neighborhoods::nearest(6.4969, 2.6289));
        // Sèmè-Kpodji n'a pas de voisin à l'est : 1 900 m y sont encore, 2 100 m n'y sont plus.
        ['lat' => $lat, 'lng' => $lng] = Neighborhoods::position('Sèmè-Kpodji');
        $this->assertSame('Sèmè-Kpodji', Neighborhoods::nearest($lat, $lng + 1900 / 110_500));
        $this->assertNull(Neighborhoods::nearest($lat, $lng + 2100 / 110_500));
        $this->assertNull(Neighborhoods::nearest(0, 0));
    }

    public function test_la_position_d_un_quartier(): void
    {
        $this->assertSame(['lat' => 6.37547, 'lng' => 2.36923], Neighborhoods::position('Agla'));
        $this->assertNull(Neighborhoods::position('Ouidah'));
    }

    public function test_chaque_quartier_est_a_sa_place(): void
    {
        $names = Neighborhoods::names();

        $this->assertCount(64, $names);
        $this->assertSame($names, array_unique($names));
        foreach ($names as $name) {
            ['lat' => $lat, 'lng' => $lng] = Neighborhoods::position($name);
            $this->assertLessThan(40_000, PlaceText::distanceMeters($lat, $lng, 6.3654, 2.4183), $name);
            $this->assertSame($name, Neighborhoods::nearest($lat, $lng));
        }
    }
}
