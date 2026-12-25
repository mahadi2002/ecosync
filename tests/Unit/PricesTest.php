<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Energy\Prices;
use PHPUnit\Framework\TestCase;

/** J3-4, LEAD-3: one price model, each kWh at the price of its place and hour. */
final class PricesTest extends TestCase
{
    private const CAMPUS = ['code' => 'MT-5', 'name' => 'General', 'flat' => 12.58, 'off_peak' => 11.32, 'peak' => 15.72];
    private const HOME = ['code' => 'LT-A', 'name' => 'Residential', 'flat' => 8.0, 'off_peak' => 8.0, 'peak' => 8.0];

    /** @param array<string, string> $settings */
    private static function prices(array $settings = []): Prices
    {
        return new Prices([1 => self::CAMPUS, 2 => self::HOME], $settings);
    }

    public function testEachHourPaysItsOwnPrice(): void
    {
        self::assertEqualsWithDelta(11.32 + 15.72, self::prices()->costOfHours(1, [16 => 1.0, 17 => 1.0]), 1e-9);
        self::assertEqualsWithDelta(15.72 + 11.32, self::prices()->costOfHours(1, [22 => 1.0, 23 => 1.0]), 1e-9);
        self::assertEqualsWithDelta(16.0, self::prices()->costOfHours(2, [16 => 1.0, 17 => 1.0]), 1e-9, 'a home has one price');
        self::assertEqualsWithDelta(0.5 * 11.32 + 0.5 * 15.72, self::prices(['peak_start' => '17:30'])->costOfHours(1, [17 => 1.0]), 1e-9);
    }

    public function testThePriceThroughTheDayAndAPeakPastMidnight(): void
    {
        self::assertSame([0 => 11.32, 61200 => 15.72, 82800 => 11.32], self::prices()->through(1));
        self::assertSame([0 => 15.72, 3600 => 11.32, 79200 => 15.72], self::prices(['peak_start' => '22:00', 'peak_end' => '01:00'])->through(1));
    }

    public function testOnlyAPlaceWithADearerPeakFillsItsBatteryBeforeIt(): void
    {
        self::assertTrue(self::prices()->peakCostsMore(1));
        self::assertFalse(self::prices()->peakCostsMore(2));
        self::assertFalse(self::prices()->peakCostsMore(99), 'an unknown place counts as a home');
    }

    public function testBadSettingsFallBackAndTheNoteNamesEveryClassOnce(): void
    {
        $bad = self::prices(['peak_start' => '25:00', 'peak_end' => '', 'export_rate_bdt_per_kwh' => '-1']);
        self::assertSame(['17:00', '23:00'], $bad->window());
        self::assertSame(6.0, $bad->exportRate());
        self::assertSame('BDT 11.32 per kWh, BDT 15.72 from 17:00 to 23:00 (class MT-5); BDT 8.00 per kWh (average home price)', $bad->note([1, 2, 3]));
        self::assertSame('', $bad->note([]));
    }
}
