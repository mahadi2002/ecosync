<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SolarService;
use App\Solar\SolarMath;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** SCRUM-124: the solar estimate, the measured energy of inverter readings, and where the solar energy goes. */
final class SolarMathTest extends TestCase
{
    public function testTwoKilowattsAt600WattsPerSquareMetreGive1Point2KilowattsTimesThePerformanceRatio(): void
    {
        self::assertSame(0.75, SolarMath::PERFORMANCE_RATIO);
        self::assertEqualsWithDelta(1.2 * SolarMath::PERFORMANCE_RATIO, SolarMath::estimateKw(2.0, 600.0), 1e-9);
        self::assertEqualsWithDelta(0.9, SolarMath::estimateKw(2.0, 600.0), 1e-9);
    }

    public function testNoSunGivesNothingAndUnknownSunGivesNoEstimate(): void
    {
        self::assertSame(0.0, SolarMath::estimateKw(5.0, 0.0));
        self::assertSame(0.0, SolarMath::estimateKw(5.0, -20.0), 'never below 0');
        self::assertNull(SolarMath::estimateKw(5.0, null));
    }

    public function testEnergyCountsOnlyTheMinutesOfTheHourThatPassed(): void
    {
        self::assertEqualsWithDelta(0.9, SolarMath::estimateKwh(2.0, 600.0, 60), 1e-9);
        self::assertEqualsWithDelta(0.45, SolarMath::estimateKwh(2.0, 600.0, 30), 1e-9);
        self::assertEqualsWithDelta(0.9, SolarMath::estimateKwh(2.0, 600.0, 90), 1e-9, 'an hour holds at most 60 minutes');
    }

    public function testAReadingCountsUntilTheNextOneForAtMostTenMinutes(): void
    {
        $kwh = SolarMath::measuredKwhByHour([
            ['at' => '2026-12-01 10:00:00', 'watts' => 1200.0], // until 10:05: 5 min
            ['at' => '2026-12-01 10:05:00', 'watts' => 600.0],  // gap of 50 min: only 10 min count
            ['at' => '2026-12-01 10:55:00', 'watts' => 3000.0], // to 11:05, split 5 + 5 minutes
            ['at' => '2026-12-01 11:30:00', 'watts' => 1800.0], // last one: 10 min
        ], '2026-12-01 23:59:59');
        self::assertEqualsWithDelta(1200 * 5 / 60000 + 600 * 10 / 60000 + 3000 * 5 / 60000, $kwh['2026-12-01 10:00:00'], 1e-9);
        self::assertEqualsWithDelta(3000 * 5 / 60000 + 1800 * 10 / 60000, $kwh['2026-12-01 11:00:00'], 1e-9);
    }

    public function testAReadingDoesNotCountPastTheEndOfThePeriod(): void
    {
        $kwh = SolarMath::measuredKwhByHour([['at' => '2026-12-31 23:55:00', 'watts' => 6000.0]], '2026-12-31 23:59:59');
        self::assertEqualsWithDelta(6000 * 5 / 60000, $kwh['2026-12-31 23:00:00'], 1e-9);
    }

    public function testAReadingThatCrossesTheHourIsSplitAndTheCoveredSecondsAreCounted(): void
    {
        $h = SolarMath::measuredByHour([['at' => '2026-12-01 10:55:00', 'watts' => 1200.0]], '2026-12-01 23:59:59');
        self::assertSame(['2026-12-01 10:00:00', '2026-12-01 11:00:00'], array_keys($h));
        self::assertSame(300, $h['2026-12-01 10:00:00']['seconds']);
        self::assertSame(300, $h['2026-12-01 11:00:00']['seconds']);
        self::assertEqualsWithDelta(0.1, $h['2026-12-01 10:00:00']['kwh'], 1e-9);
        self::assertEqualsWithDelta(0.1, $h['2026-12-01 11:00:00']['kwh'], 1e-9);
    }

    public function testAReadingBeforeThePeriodCountsOnlyItsMinutesInsideIt(): void
    {
        $h = SolarMath::measuredByHour([['at' => '2026-05-31 23:55:00', 'watts' => 1200.0]], '2026-06-30 23:59:59', '2026-06-01 00:00:00');
        self::assertSame(['2026-06-01 00:00:00'], array_keys($h));
        self::assertSame(300, $h['2026-06-01 00:00:00']['seconds']);
        self::assertEqualsWithDelta(0.1, $h['2026-06-01 00:00:00']['kwh'], 1e-9);
    }

    public function testAnInverterEveryFifteenMinutesLeavesTheRestOfTheHourToTheEstimate(): void
    {
        $readings = [];
        foreach ([0, 15, 30, 45] as $minute) {
            $readings[] = ['at' => sprintf('2026-12-01 10:%02d:00', $minute), 'watts' => 1200.0];
        }
        $h = SolarMath::measuredByHour($readings, '2026-12-01 23:59:59')['2026-12-01 10:00:00'];
        self::assertSame(2400, $h['seconds'], '4 readings x 10 minutes');
        self::assertEqualsWithDelta(0.8, $h['kwh'], 1e-9);
        // 2 kW at 400 W/m2 is 0.6 kWh in a whole hour; 20 minutes are left uncovered.
        self::assertEqualsWithDelta(0.2, SolarMath::uncoveredEstimateKwh(2.0, 400.0, 60, $h['seconds']), 1e-9);
        self::assertEqualsWithDelta(0.6, SolarMath::uncoveredEstimateKwh(2.0, 400.0, 60, 0), 1e-9, 'no readings: the whole estimate');
        self::assertSame(0.0, SolarMath::uncoveredEstimateKwh(2.0, 400.0, 60, 3600), 'fully covered: no estimate');
        self::assertSame(0.0, SolarMath::uncoveredEstimateKwh(2.0, 400.0, 20, 1800), 'the clock passed only 20 minutes');
    }

    public function testOnlyFreshWeatherForTodayIsSavedAsSunlight(): void
    {
        $now = new DateTimeImmutable('2026-12-21 13:20:00');
        $payload = ['current' => ['time' => '2026-12-21T13:15', 'shortwave_radiation' => 450]];
        $row = static fn (string $fetched, int $ok = 1, mixed $p = null): array => ['payload' => $p ?? $payload, 'fetched_at' => $fetched, 'ok' => $ok];
        self::assertTrue(SolarService::weatherIsFresh($row('2026-12-21 13:15:00'), $now));
        self::assertTrue(SolarService::weatherIsFresh($row('2026-12-21 12:20:00'), $now), 'an hour old is still fine');
        self::assertFalse(SolarService::weatherIsFresh(null, $now), 'nothing cached');
        self::assertFalse(SolarService::weatherIsFresh($row('2026-12-21 13:15:00', 0), $now), 'the last fetch failed');
        self::assertFalse(SolarService::weatherIsFresh($row('2026-12-21 12:00:00'), $now), 'over an hour old');
        self::assertFalse(SolarService::weatherIsFresh($row('2026-12-20 23:50:00'), new DateTimeImmutable('2026-12-21 00:10:00')), 'yesterday\'s forecast');
        self::assertFalse(SolarService::weatherIsFresh($row('2026-12-21 13:15:00', 1, ['current' => ['time' => '2026-12-20T13:15']]), $now), 'the answer is for another day');
    }

    public function testSolarCoversTheLoadAndTheRestIsNotCountedWithoutABattery(): void
    {
        $f = SolarMath::flows([
            '2026-12-01 12:00:00' => ['solar' => 3.0, 'load' => 1.0],
            '2026-12-01 19:00:00' => ['solar' => 0.0, 'load' => 2.0],
        ], 0.0);
        self::assertEqualsWithDelta(3.0, $f['solar_kwh'], 1e-9);
        self::assertEqualsWithDelta(1.0, $f['used_kwh'], 1e-9);
        self::assertEqualsWithDelta(2.0, $f['grid_kwh'], 1e-9);
    }

    public function testABatteryMovesSurplusToTheEveningOfTheSameDayOnly(): void
    {
        $f = SolarMath::flows([
            '2026-12-02 08:00:00' => ['solar' => 0.0, 'load' => 1.0], // next day starts with an empty battery
            '2026-12-01 19:00:00' => ['solar' => 0.0, 'load' => 2.0],
            '2026-12-01 12:00:00' => ['solar' => 4.0, 'load' => 1.0], // 3 surplus, battery holds 1.5
        ], 1.5);
        self::assertEqualsWithDelta(1.0 + 1.5, $f['used_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.5 + 1.0, $f['grid_kwh'], 1e-9);
    }

    public function testBasisIsMeasuredEstimatedOrMixed(): void
    {
        self::assertSame('measured', SolarMath::basis(2.0, 0.0));
        self::assertSame('estimated', SolarMath::basis(0.0, 2.0));
        self::assertSame('estimated', SolarMath::basis(0.0, 0.0));
        self::assertSame('mixed', SolarMath::basis(1.0, 1.0));
    }

    public function testTheDashboardFiguresUseTheEstimateUnlessTheInverterReportedInTheLastTenMinutes(): void
    {
        $now = new DateTimeImmutable('2026-12-01 12:00:00');
        $site = ['solar_kw' => 2.0, 'last_reading_at' => null, 'last_reading_watts' => null];
        $estimated = SolarService::siteNow($site, ['watts' => 1500, 'all_measured' => true], 600.0, $now);
        self::assertNotNull($estimated);
        self::assertEqualsWithDelta(0.9, $estimated['solar_kw'], 1e-9);
        self::assertSame('estimated', $estimated['solar_basis']);
        self::assertEqualsWithDelta(0.9, $estimated['used_from_solar_kw'], 1e-9);
        self::assertEqualsWithDelta(0.6, $estimated['grid_kw'], 1e-9, 'grid = load - solar');

        $site = ['solar_kw' => 2.0, 'last_reading_at' => '2026-12-01 11:55:00', 'last_reading_watts' => 2400.0];
        $measured = SolarService::siteNow($site, ['watts' => 1500, 'all_measured' => true], 600.0, $now);
        self::assertNotNull($measured);
        self::assertSame('measured', $measured['solar_basis']);
        self::assertEqualsWithDelta(2.4, $measured['solar_kw'], 1e-9);
        self::assertEqualsWithDelta(1.5, $measured['used_from_solar_kw'], 1e-9);
        self::assertSame(0.0, $measured['grid_kw'], 'never below 0');
        self::assertSame('measured', $measured['flow_basis']);

        $site['last_reading_at'] = '2026-12-01 11:49:00';
        self::assertSame('estimated', SolarService::siteNow($site, ['watts' => 0, 'all_measured' => true], 600.0, $now)['solar_basis'] ?? null);
        self::assertNull(SolarService::siteNow(['solar_kw' => null, 'last_reading_at' => null, 'last_reading_watts' => null], ['watts' => 0, 'all_measured' => true], 600.0, $now));
    }

    public function testSizesAreNumbersFromZeroUpAndZeroMeansNone(): void
    {
        self::assertSame(3.5, SolarService::amount('3.5', 'Size', 100));
        self::assertSame(2.0, SolarService::amount(2, 'Size', 100));
        self::assertNull(SolarService::amount(0, 'Size', 100));
        self::assertNull(SolarService::amount('', 'Size', 100));
        self::assertNull(SolarService::amount(null, 'Size', 100));
        foreach (['abc', -1, 101, [3], true, 'INF'] as $bad) {
            try {
                SolarService::amount($bad, 'Size', 100);
                self::fail('accepted ' . json_encode($bad));
            } catch (\App\Exceptions\ValidationException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
