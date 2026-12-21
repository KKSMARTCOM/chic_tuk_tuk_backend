<?php

namespace Tests\Unit\Finance;

use App\Domains\Finance\Domain\Rules\EarningsPeriod;
use PHPUnit\Framework\TestCase;

class EarningsPeriodTest extends TestCase
{
    public function test_un_seau_par_jour_quelle_que_soit_la_longueur(): void
    {
        $days = EarningsPeriod::buckets('2026-12-01', '2026-12-08');
        $this->assertCount(8, $days);
        $this->assertSame(['start' => '2026-12-08', 'end' => '2026-12-08'], $days[7]);

        $year = EarningsPeriod::buckets('2026-01-01', '2026-12-08');
        $this->assertCount(342, $year);
        $this->assertSame(['start' => '2026-01-01', 'end' => '2026-01-01'], $year[0]);
        $this->assertSame(['start' => '2026-12-08', 'end' => '2026-12-08'], $year[341]);

        $this->assertSame(['2026-10', '2026-11', '2026-12'], EarningsPeriod::monthsTouched('2026-10-15', '2026-12-08'));
        $this->assertSame(['2025-12', '2026-01'], EarningsPeriod::monthsTouched('2025-12-31', '2026-01-01'));
    }

    public function test_la_periode_precedente(): void
    {
        $this->assertSame(['2026-07-24', '2026-09-30'], EarningsPeriod::previousRange('2026-10-01', '2026-12-08'));
        $this->assertSame(['2026-11-23', '2026-11-30'], EarningsPeriod::previousRange('2026-12-01', '2026-12-08'));
        $this->assertSame(['2026-12-07', '2026-12-07'], EarningsPeriod::previousRange('2026-12-08', '2026-12-08'));
    }

    public function test_le_nombre_de_jours(): void
    {
        $this->assertSame(69, EarningsPeriod::length('2026-10-01', '2026-12-08'));
        $this->assertSame(1, EarningsPeriod::length('2026-12-08', '2026-12-08'));
    }
}
