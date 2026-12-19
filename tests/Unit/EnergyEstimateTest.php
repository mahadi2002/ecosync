<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Devices\EnergyEstimate;
use PHPUnit\Framework\TestCase;

/** SCRUM-112: the set-up wizard's estimate, kWh = watts x hours / 1000, a month of 30 days. */
final class EnergyEstimateTest extends TestCase
{
    public function testAFanAt75WattsFor8HoursIs0Point6KwhADay(): void
    {
        self::assertEqualsWithDelta(0.6, EnergyEstimate::dailyKwh(75, 8), 1e-9);
        self::assertEqualsWithDelta(1.2, EnergyEstimate::dailyKwh(75, 8, 2), 1e-9, 'two fans');
        self::assertEqualsWithDelta(0.0, EnergyEstimate::dailyKwh(150, 0), 1e-9, 'never on');
        self::assertEqualsWithDelta(3.6, EnergyEstimate::dailyKwh(150, 24), 1e-9, 'a fridge all day');
    }

    public function testAMonthIsThirtyDaysAndTheBillUsesTheTariff(): void
    {
        self::assertEqualsWithDelta(18.0, EnergyEstimate::monthlyKwh(0.6), 1e-9);
        $summary = EnergyEstimate::summary(0.6, 8.0);
        self::assertSame(0.6, $summary['daily_kwh']);
        self::assertSame(18.0, $summary['monthly_kwh']);
        self::assertSame(144.0, $summary['monthly_bdt'], '18 kWh at 8 BDT');
        self::assertSame(30, $summary['days_per_month']);
        self::assertSame(1.23, EnergyEstimate::summary(1.2345, 8.0)['daily_kwh'], 'rounded for display');
    }
}
