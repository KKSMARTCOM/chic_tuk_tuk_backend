<?php

namespace Tests\Unit\Finance;

use App\Domains\Finance\Domain\Rules\EarningsPeriod;
use PHPUnit\Framework\TestCase;

class EarningsPeriodTest extends TestCase
{
    public function test_les_mois_touches(): void
    {
        $this->assertSame(['2026-10', '2026-11', '2026-12'], EarningsPeriod::monthsTouched('2026-10-15', '2026-12-08'));
        $this->assertSame(['2025-12', '2026-01'], EarningsPeriod::monthsTouched('2025-12-31', '2026-01-01'));
    }

    public function test_le_mois_d_avant_existe_si_un_contrat_courait_deja(): void
    {
        $this->assertSame('2026-09', EarningsPeriod::leadMonth('2026-10-01', '2026-01-05'));
        $this->assertSame('2026-09', EarningsPeriod::leadMonth('2026-10-15', '2026-01-05'));
        $this->assertSame('2026-09', EarningsPeriod::leadMonth('2026-10-01', '2026-09-30'));
        $this->assertSame('2025-12', EarningsPeriod::leadMonth('2026-01-01', '2025-06-02'));
        // Depuis le début : rien avant le premier contrat.
        $this->assertNull(EarningsPeriod::leadMonth('2026-10-01', '2026-10-01'));
        $this->assertNull(EarningsPeriod::leadMonth('2026-10-20', '2026-10-03'));
        $this->assertNull(EarningsPeriod::leadMonth('2026-10-01', null));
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
