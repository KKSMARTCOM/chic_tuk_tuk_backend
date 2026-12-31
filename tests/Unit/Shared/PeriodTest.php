<?php

namespace Tests\Unit\Shared;

use App\Shared\Support\Period;
use PHPUnit\Framework\TestCase;

class PeriodTest extends TestCase
{
    public function test_un_point_par_jour_jusqu_a_45_jours_puis_par_semaine(): void
    {
        $this->assertSame('day', (new Period('2026-11-01', '2026-12-15'))->granularity());
        $this->assertSame('week', (new Period('2026-11-01', '2026-12-16'))->granularity());
    }

    public function test_les_bornes_sont_comprises(): void
    {
        $this->assertSame(1, (new Period('2027-01-01', '2027-01-01'))->length());
        $this->assertSame(45, (new Period('2026-11-01', '2026-12-15'))->length());
    }

    public function test_une_tranche_par_jour(): void
    {
        $this->assertSame([
            ['start' => '2026-12-31', 'end' => '2026-12-31'],
            ['start' => '2027-01-01', 'end' => '2027-01-01'],
        ], (new Period('2026-12-31', '2027-01-01'))->buckets());
    }

    public function test_les_semaines_sont_entieres_jusqu_au_dernier_jour(): void
    {
        $buckets = (new Period('2026-11-01', '2026-12-16'))->buckets();

        $this->assertCount(7, $buckets);
        $this->assertSame(['start' => '2026-11-01', 'end' => '2026-11-04'], $buckets[0]);
        $this->assertSame(['start' => '2026-11-05', 'end' => '2026-11-11'], $buckets[1]);
        $this->assertSame(['start' => '2026-12-10', 'end' => '2026-12-16'], $buckets[6]);
    }

    public function test_une_duree_faite_de_semaines_entieres_n_a_pas_de_reste(): void
    {
        $this->assertSame([
            ['start' => '2026-12-01', 'end' => '2026-12-07'],
            ['start' => '2026-12-08', 'end' => '2026-12-14'],
        ], (new Period('2026-12-01', '2026-12-14'))->buckets('week'));
    }

    public function test_un_reste_de_un_a_trois_jours_rejoint_la_premiere_semaine(): void
    {
        // Trois mois : 92 jours, soit treize semaines et un jour.
        $buckets = (new Period('2026-10-01', '2026-12-31'))->buckets();

        $this->assertCount(13, $buckets);
        $this->assertSame(['start' => '2026-10-01', 'end' => '2026-10-08'], $buckets[0]);
        $this->assertSame(['start' => '2026-12-25', 'end' => '2026-12-31'], $buckets[12]);
    }

    public function test_le_pas_peut_etre_impose(): void
    {
        $this->assertCount(2, (new Period('2026-12-01', '2026-12-11'))->buckets('week'));
        $this->assertCount(1, (new Period('2026-12-01', '2026-12-02'))->buckets('week'));
    }
}
