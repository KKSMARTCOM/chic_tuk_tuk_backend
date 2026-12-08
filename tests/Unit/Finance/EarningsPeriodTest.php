<?php

namespace Tests\Unit\Finance;

use App\Domains\Finance\Domain\Rules\EarningsPeriod;
use PHPUnit\Framework\TestCase;

class EarningsPeriodTest extends TestCase
{
    public function test_la_granularite_suit_la_longueur(): void
    {
        $this->assertSame('day', EarningsPeriod::granularity('2026-11-01', '2026-12-01'));
        $this->assertSame('week', EarningsPeriod::granularity('2026-11-01', '2026-12-02'));
        $this->assertSame('week', EarningsPeriod::granularity('2026-10-08', '2026-12-08'));
        $this->assertSame('month', EarningsPeriod::granularity('2026-10-01', '2026-12-08'));
        $this->assertSame('day', EarningsPeriod::granularity('2026-12-08', '2026-12-08'));
    }

    public function test_les_seaux(): void
    {
        $days = EarningsPeriod::buckets('2026-12-01', '2026-12-08');
        $this->assertCount(8, $days);
        $this->assertSame(['start' => '2026-12-08', 'end' => '2026-12-08'], $days[7]);

        $weeks = EarningsPeriod::buckets('2026-08-10', '2026-09-20');
        $this->assertCount(6, $weeks);
        $this->assertSame(['start' => '2026-08-10', 'end' => '2026-08-16'], $weeks[0]);
        $this->assertSame(['start' => '2026-09-14', 'end' => '2026-09-20'], $weeks[5]);

        $this->assertSame(['start' => '2026-10-08', 'end' => '2026-12-08'], [
            'start' => EarningsPeriod::buckets('2026-10-08', '2026-12-08')[0]['start'],
            'end' => array_slice(EarningsPeriod::buckets('2026-10-08', '2026-12-08'), -1)[0]['end'],
        ]);

        $this->assertSame([
            ['start' => '2026-09-15', 'end' => '2026-09-30'],
            ['start' => '2026-10-01', 'end' => '2026-10-31'],
            ['start' => '2026-11-01', 'end' => '2026-11-30'],
            ['start' => '2026-12-01', 'end' => '2026-12-08'],
        ], EarningsPeriod::buckets('2026-09-15', '2026-12-08'));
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
