<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\EnergyBasis;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** SCRUM-111: energy from a recent sensor reading is measured; from rated watts it is estimated. */
final class EnergyBasisTest extends TestCase
{
    public function testNowIsMeasuredOnlyWithASensorReadingInTheLastTenMinutes(): void
    {
        $now = new DateTimeImmutable('2026-12-21 10:00:00');
        self::assertSame(10, EnergyBasis::WINDOW_MINUTES);
        self::assertSame('measured', EnergyBasis::now('2026-12-21 09:55:00', $now));
        self::assertSame('measured', EnergyBasis::now('2026-12-21 09:50:00', $now), 'the window includes its first second');
        self::assertSame('estimated', EnergyBasis::now('2026-12-21 09:49:59', $now));
        self::assertSame('estimated', EnergyBasis::now(null, $now), 'no sensor at all');
        self::assertSame('estimated', EnergyBasis::now('', $now));
    }

    public function testAPeriodIsMeasuredWhenTheSensorLastReportedInsideIt(): void
    {
        $from = '2026-12-01 00:00:00';
        $to = '2026-12-31 23:59:59';
        self::assertSame('measured', EnergyBasis::forPeriod('2026-12-15 08:00:00', $from, $to));
        self::assertSame('measured', EnergyBasis::forPeriod('2027-01-01 00:09:00', $from, $to), 'a reading just after the end');
        self::assertSame('estimated', EnergyBasis::forPeriod('2027-01-02 00:00:00', $from, $to), 'only the last report is kept: assume estimated');
        self::assertSame('estimated', EnergyBasis::forPeriod('2026-11-30 23:59:59', $from, $to));
        self::assertSame('estimated', EnergyBasis::forPeriod(null, $from, $to));
    }
}
