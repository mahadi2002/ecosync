<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Simulation\EnergyIntegrator;
use PHPUnit\Framework\TestCase;

/** SCRUM-36 (FR-16): kWh from one simulated day of readings and state changes. No database needed. */
final class EnergyIntegratorTest extends TestCase
{
    private const H = 3600;

    private static function reading(int $device, int $second, float $watts): array
    {
        return ['device_id' => $device, 'second' => $second, 'watts' => $watts];
    }

    private static function change(int $device, int $second, string $state): array
    {
        return ['device_id' => $device, 'second' => $second, 'state' => $state];
    }

    public function testNothingReadMeansNoEnergy(): void
    {
        self::assertSame(0.0, EnergyIntegrator::kwh([], []));
    }

    public function testAReadingHoldsUntilTheEndOfTheDay(): void
    {
        // 1000 W from 12:00 to 24:00 = 12 kWh
        self::assertEqualsWithDelta(12.0, EnergyIntegrator::kwh([self::reading(1, 12 * self::H, 1000)], []), 1e-9);
    }

    public function testAReadingHoldsUntilTheNextReadingOfTheSameDevice(): void
    {
        $readings = [
            self::reading(1, 8 * self::H, 1000),   // 08:00-10:00 = 2 kWh
            self::reading(2, 9 * self::H, 500),    // other device, 09:00-24:00 = 7.5 kWh
            self::reading(1, 10 * self::H, 0),     // device 1 idle from 10:00
        ];
        self::assertEqualsWithDelta(9.5, EnergyIntegrator::kwh($readings, []), 1e-9);
    }

    public function testOffCutsTheDrawAndOnBringsTheLastReadingBack(): void
    {
        $readings = [self::reading(1, 0, 2000)];
        $changes = [self::change(1, 6 * self::H, 'OFF'), self::change(1, 18 * self::H, 'ON')];
        // ON 00:00-06:00 and 18:00-24:00 = 12 h x 2 kW
        self::assertEqualsWithDelta(24.0, EnergyIntegrator::kwh($readings, $changes), 1e-9);
    }

    public function testPausedDrawsNothingAndThrottledDrawsHalf(): void
    {
        $readings = [self::reading(1, 0, 1000), self::reading(2, 0, 1000)];
        $changes = [self::change(1, 12 * self::H, 'PAUSED'), self::change(2, 12 * self::H, 'THROTTLED')];
        // device 1: 12 kWh; device 2: 12 kWh + 12 h x 0.5 kW = 18 kWh
        self::assertEqualsWithDelta(30.0, EnergyIntegrator::kwh($readings, $changes), 1e-9);
    }

    public function testInitialStateIsUsedUntilTheFirstChange(): void
    {
        $readings = [self::reading(1, 0, 1000)];
        $changes = [self::change(1, 20 * self::H, 'ON')];
        self::assertEqualsWithDelta(4.0, EnergyIntegrator::kwh($readings, $changes, [1 => 'OFF']), 1e-9);
    }

    public function testChangeAndReadingAtTheSameSecondBothApply(): void
    {
        $readings = [self::reading(1, 0, 1000), self::reading(1, 12 * self::H, 3000)];
        $changes = [self::change(1, 12 * self::H, 'THROTTLED')];
        // 12 kWh, then 3000 W x 0.5 for 12 h = 18 kWh
        self::assertEqualsWithDelta(30.0, EnergyIntegrator::kwh($readings, $changes), 1e-9);
    }

    public function testTheLastChangeAtTheSameSecondWins(): void
    {
        $readings = [self::reading(1, 0, 1000)];
        $changes = [self::change(1, 12 * self::H, 'OFF'), self::change(1, 12 * self::H, 'ON')];
        self::assertEqualsWithDelta(24.0, EnergyIntegrator::kwh($readings, $changes), 1e-9);
    }

    public function testTheDayEndCanBeGiven(): void
    {
        self::assertEqualsWithDelta(1.0, EnergyIntegrator::kwh([self::reading(1, 0, 1000)], [], [], self::H), 1e-9);
    }

    public function testStateFactors(): void
    {
        self::assertSame(1.0, EnergyIntegrator::stateFactor('ON'));
        self::assertSame(0.5, EnergyIntegrator::stateFactor('THROTTLED'));
        self::assertSame(0.0, EnergyIntegrator::stateFactor('OFF'));
        self::assertSame(0.0, EnergyIntegrator::stateFactor('PAUSED'));
    }
}
