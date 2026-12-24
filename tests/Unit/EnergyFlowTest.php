<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Energy\EnergyFlow;
use App\Energy\Prices;
use PHPUnit\Framework\TestCase;

/** CR-003: solar first, then the battery, then the grid, minute by minute. */
final class EnergyFlowTest extends TestCase
{
    public function testSolarCoversTheLoadFirstAndTheGridGivesOnlyTheRest(): void
    {
        $m = EnergyFlow::minute(3000.0, 5000.0, 0.0, 0.0, false, true);

        self::assertSame(3000.0, $m['solar_used_w']);
        self::assertSame(2000.0, $m['import_w']);
        self::assertSame(0.0, $m['export_w']);
    }

    public function testSurplusChargesTheBatteryBeforeAnyIsExported(): void
    {
        // 10 kWh battery at its reserve: it takes up to 5 kW (0.5C).
        $m = EnergyFlow::minute(9000.0, 2000.0, 1000.0, 10000.0, false, true);

        self::assertSame(2000.0, $m['solar_used_w']);
        self::assertSame(5000.0, $m['charge_w'], 'limited by the charge power');
        self::assertSame(2000.0, $m['export_w'], 'only what the battery cannot take goes to the grid');
        self::assertSame(0.0, $m['import_w']);
        self::assertEqualsWithDelta(1000.0 + 5000 * EnergyFlow::CHARGE_EFFICIENCY / 60, $m['soc_wh'], 1e-9);
    }

    public function testAFullBatterySendsAllTheSurplusToTheGrid(): void
    {
        $m = EnergyFlow::minute(6000.0, 1000.0, 10000.0, 10000.0, false, true);

        self::assertSame(0.0, $m['charge_w']);
        self::assertSame(5000.0, $m['export_w']);
    }

    public function testWithoutExportTheSurplusIsCurtailedNotSent(): void
    {
        $m = EnergyFlow::minute(6000.0, 1000.0, 0.0, 0.0, false, false);

        self::assertSame(0.0, $m['export_w']);
        self::assertSame(5000.0, $m['curtailed_w']);
    }

    public function testTheBatteryIsSavedForThePeakAndCoversItThen(): void
    {
        $offPeak = EnergyFlow::minute(0.0, 3000.0, 8000.0, 10000.0, false, true);
        self::assertSame(0.0, $offPeak['discharge_w'], 'outside the peak the grid is cheaper and the battery waits');
        self::assertSame(3000.0, $offPeak['import_w']);

        $peak = EnergyFlow::minute(0.0, 3000.0, 8000.0, 10000.0, true, true);
        self::assertSame(3000.0, $peak['discharge_w']);
        self::assertSame(0.0, $peak['import_w']);
        self::assertEqualsWithDelta(8000.0 - 3000 / 60, $peak['soc_wh'], 1e-9);
    }

    public function testTheBatteryNeverGoesBelowItsReserve(): void
    {
        $reserve = 10000.0 * EnergyFlow::RESERVE_SHARE;
        $m = EnergyFlow::minute(0.0, 4000.0, $reserve + 20.0, 10000.0, true, true);

        // 20 Wh above the reserve is 1200 W for one minute.
        self::assertEqualsWithDelta(1200.0, $m['discharge_w'], 1e-9);
        self::assertEqualsWithDelta(2800.0, $m['import_w'], 1e-9);
        self::assertEqualsWithDelta($reserve, $m['soc_wh'], 1e-9);
        self::assertSame($reserve, EnergyFlow::startOfDayWh(10000.0));
    }

    public function testEnergyIsConservedEveryMinute(): void
    {
        foreach ([[9000.0, 2000.0, 1000.0, 10000.0, true], [500.0, 7000.0, 9000.0, 10000.0, true], [4000.0, 4000.0, 0.0, 0.0, false]] as [$s, $l, $soc, $cap, $peak]) {
            $m = EnergyFlow::minute($s, $l, $soc, $cap, $peak, true);
            self::assertEqualsWithDelta($m['solar_w'], $m['solar_used_w'] + $m['charge_w'] + $m['export_w'] + $m['curtailed_w'], 1e-9, 'solar goes somewhere');
            self::assertEqualsWithDelta($m['load_w'], $m['solar_used_w'] + $m['discharge_w'] + $m['import_w'], 1e-9, 'load comes from somewhere');
        }
    }

    public function testThePeakWindowWrapsPastMidnight(): void
    {
        self::assertTrue(EnergyFlow::isPeak('17:00', '17:00', '23:00'));
        self::assertTrue(EnergyFlow::isPeak('22:59', '17:00', '23:00'));
        self::assertFalse(EnergyFlow::isPeak('23:00', '17:00', '23:00'));
        self::assertTrue(EnergyFlow::isPeak('01:00', '22:00', '06:00'));
        self::assertFalse(EnergyFlow::isPeak('12:00', '22:00', '06:00'));
        self::assertFalse(EnergyFlow::isPeak('12:00', '17:00', '17:00'), 'an empty window is never peak');
    }

    public function testTotalsAndMoney(): void
    {
        $row = static fn (float $solar, float $load, float $used, float $in, float $out, float $export, float $import, bool $peak): array =>
            ['solar_w' => $solar, 'load_w' => $load, 'solar_used_w' => $used, 'charge_w' => $in, 'discharge_w' => $out, 'export_w' => $export, 'curtailed_w' => 0.0, 'import_w' => $import, 'peak' => $peak];
        // 60 minutes of 6 kW solar on a 1 kW load, 3 kW to the battery, 2 kW exported; then 60 peak minutes of 4 kW load, 1 kW from the battery.
        $minutes = array_merge(
            array_fill(0, 60, $row(6000, 1000, 1000, 3000, 0, 2000, 0, false)),
            array_fill(0, 60, $row(0, 4000, 0, 0, 1000, 0, 3000, true)),
        );
        $t = EnergyFlow::totals($minutes);

        self::assertSame(6.0, $t['solar_kwh']);
        self::assertSame(5.0, $t['load_kwh']);
        self::assertSame(2.0, $t['export_kwh']);
        self::assertSame(3.0, $t['import_kwh']);
        self::assertSame(3.0, $t['import_peak_kwh']);
        self::assertSame(3.0, $t['peak_import_kw']);
        self::assertSame(round(4 / 6, 3), $t['self_consumption'], 'used 1 + stored 3 of 6');
        self::assertSame(0.4, $t['self_sufficiency'], 'solar 1 + battery 1 of a 5 kWh load');

        $money = EnergyFlow::money($t, new Prices([1 => ['code' => 'X', 'name' => 'x', 'flat' => 9.0, 'off_peak' => 8.0, 'peak' => 12.0]], []), 1);
        self::assertSame(36.0, $money['import_bdt'], 'all 3 kWh at the peak price');
        self::assertSame(12.0, $money['export_bdt']);
        self::assertSame(24.0, $money['net_bdt']);
    }

    /** Load far above the sun, as in the UIU campus: without the top-up the battery would never work. */
    public function testABatteryTheSunCannotFillIsFullAtThePeakAndEmptyAfterIt(): void
    {
        $capacity = 200000.0;
        $soc = EnergyFlow::startOfDayWh($capacity);
        $rows = [];
        for ($minute = 0; $minute < 1440; $minute++) {
            $time = gmdate('H:i', $minute * 60);
            $peak = EnergyFlow::isPeak($time, '17:00', '23:00');
            $solar = $minute >= 420 && $minute < 1080 ? 90000.0 : 0.0;
            $top = $peak ? 0.0 : EnergyFlow::topUpW($soc, $capacity, EnergyFlow::minutesUntil($time, '17:00'));
            $m = EnergyFlow::minute($solar, 370000.0, $soc, $capacity, $peak, true, $top);
            self::assertEqualsWithDelta($m['load_w'] + EnergyFlow::gridChargeW($m), $m['solar_used_w'] + $m['discharge_w'] + $m['import_w'], 0.001);
            if ($minute === 12 * 60 + 59) {
                self::assertEqualsWithDelta(20000.0, $soc, 0.001, 'before the window only spare sun charges');
            }
            if ($minute === 17 * 60) {
                self::assertEqualsWithDelta($capacity, $soc, 1.0, 'full when the peak starts');
            }
            $soc = $m['soc_wh'];
            $rows[] = $m + ['peak' => $peak];
        }
        self::assertEqualsWithDelta(20000.0, $soc, 1.0, 'down to its reserve');
        $totals = EnergyFlow::totals($rows);
        self::assertEqualsWithDelta(180.0, $totals['battery_out_kwh'], 0.01);
        self::assertEqualsWithDelta(180.0 / 0.95, $totals['battery_from_grid_kwh'], 0.01);
        self::assertEqualsWithDelta(90.0 * 11 / (370.0 * 24), $totals['self_sufficiency'], 0.001, 'bought power is not "without the grid"');
        self::assertSame(1.0, $totals['self_consumption']);
    }

    public function testSpareSunComesBeforeTheGridAndNothingIsBoughtInThePeak(): void
    {
        $m = EnergyFlow::minute(4000.0, 1000.0, 5000.0, 10000.0, false, true, 2000.0);
        self::assertSame(0.0, EnergyFlow::gridChargeW($m), 'the sun already gives more than the top-up needs');
        $m = EnergyFlow::minute(1500.0, 1000.0, 5000.0, 10000.0, false, true, 2000.0);
        self::assertEqualsWithDelta(1500.0, EnergyFlow::gridChargeW($m), 0.001);
        $m = EnergyFlow::minute(0.0, 1000.0, 5000.0, 10000.0, true, true, 2000.0);
        self::assertSame(0.0, $m['charge_w']);
        self::assertSame(0.0, EnergyFlow::topUpW(1000.0, 10000.0, 241), 'too early');
        self::assertSame(0.0, EnergyFlow::topUpW(10000.0, 10000.0, 60), 'already full');
    }
}
