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

    public function test_la_derniere_semaine_s_arrete_a_la_fin_de_la_periode(): void
    {
        $buckets = (new Period('2026-11-01', '2026-12-16'))->buckets();

        $this->assertCount(7, $buckets);
        $this->assertSame(['start' => '2026-11-01', 'end' => '2026-11-07'], $buckets[0]);
        $this->assertSame(['start' => '2026-12-13', 'end' => '2026-12-16'], $buckets[6]);
    }

    public function test_le_pas_peut_etre_impose(): void
    {
        $this->assertCount(2, (new Period('2026-12-01', '2026-12-10'))->buckets('week'));
    }
}
