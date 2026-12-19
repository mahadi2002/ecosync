<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DashboardService;
use PHPUnit\Framework\TestCase;

/** KPI maths for the dashboard (FR-07, FR-08, NFR-05). No database needed. */
final class DashboardServiceTest extends TestCase
{
    public function testActiveLoadCountsOnlyDevicesThatAreOn(): void
    {
        $devices = [
            ['state' => 'ON', 'rated_watt' => 1500],
            ['state' => 'OFF', 'rated_watt' => 2000],
            ['state' => 'ON', 'rated_watt' => 240],
            ['state' => 'PAUSED', 'rated_watt' => 7000],
        ];
        self::assertSame(1740, DashboardService::activeLoadWatts($devices));
    }

    public function testActiveLoadOfNoDevicesIsZero(): void
    {
        self::assertSame(0, DashboardService::activeLoadWatts([]));
    }

    public function testCarbonLevelBoundaries(): void
    {
        self::assertSame('LOW', DashboardService::carbonLevel(399));
        self::assertSame('MEDIUM', DashboardService::carbonLevel(400));
        self::assertSame('MEDIUM', DashboardService::carbonLevel(599));
        self::assertSame('HIGH', DashboardService::carbonLevel(600));
        self::assertSame('UNKNOWN', DashboardService::carbonLevel(null));
    }

    public function testSolarLevelBoundaries(): void
    {
        self::assertSame('LOW', DashboardService::solarLevel(199));
        self::assertSame('MEDIUM', DashboardService::solarLevel(200));
        self::assertSame('HIGH', DashboardService::solarLevel(500));
        self::assertSame('UNKNOWN', DashboardService::solarLevel(null));
    }

    public function testFreshCacheIsLive(): void
    {
        $now = new \DateTimeImmutable('2026-12-17 10:00:00');
        $row = ['ok' => 1, 'fetched_at' => '2026-12-17 09:55:00'];
        self::assertSame('LIVE', DashboardService::sourceStatus($row, $now));
    }

    public function testOldOrFailedCacheIsStaleAndMissingCacheIsNoData(): void
    {
        $now = new \DateTimeImmutable('2026-12-17 10:00:00');
        self::assertSame('STALE', DashboardService::sourceStatus(['ok' => 1, 'fetched_at' => '2026-12-17 09:40:00'], $now));
        self::assertSame('STALE', DashboardService::sourceStatus(['ok' => 0, 'fetched_at' => '2026-12-17 09:59:00'], $now));
        self::assertSame('NO_DATA', DashboardService::sourceStatus(null, $now));
    }

    public function testCarbonIsReadFromTheRawApiShapeOrAFlatShape(): void
    {
        self::assertSame(612, DashboardService::carbonIntensity(['carbonIntensity' => 612, 'zone' => 'BD']));
        self::assertSame(480, DashboardService::carbonIntensity(['carbon_intensity' => 480.4]));
        self::assertNull(DashboardService::carbonIntensity(['carbonIntensity' => 'n/a']));
        self::assertNull(DashboardService::carbonIntensity(null));
    }

    public function testBannerNeverBlanksWithoutCarbonData(): void
    {
        $banner = DashboardService::banner('UNKNOWN', null);
        self::assertSame('UNKNOWN', $banner['level']);
        self::assertNotSame('', $banner['message']);
    }

    /** @return list<array{hour: string, solar_w_m2: float}> a day with its peak at 12:00 */
    private static function peakAtNoon(): array
    {
        $curve = [9 => 200, 10 => 400, 11 => 550, 12 => 600, 13 => 520, 14 => 380, 15 => 200, 16 => 80, 17 => 10];
        $out = [];
        for ($h = 0; $h < 24; $h++) {
            $out[] = ['hour' => sprintf('%02d:00', $h), 'solar_w_m2' => (float) ($curve[$h] ?? 0)];
        }
        return $out;
    }

    public function testBestWindowAtNineIsTheBlockAroundTheNoonPeak(): void
    {
        self::assertSame(['from' => '11:00', 'to' => '13:00', 'avg_w_m2' => 575, 'reason' => 'most sun'],
            DashboardService::bestWindow(self::peakAtNoon(), '09:00'));
    }

    public function testBestWindowOnlyLooksAhead(): void
    {
        self::assertSame('13:00', DashboardService::bestWindow(self::peakAtNoon(), '12:10')['from'], 'starts at the next full hour');
        self::assertSame('16:00', DashboardService::bestWindow(self::peakAtNoon(), '16:00')['from'], 'the last block ends at 18:00');
        self::assertNull(DashboardService::bestWindow(self::peakAtNoon(), '17:30'), 'nothing left today');
    }

    public function testBestWindowTiesGoToTheEarliestBlock(): void
    {
        $flat = array_map(static fn (int $h): array => ['hour' => sprintf('%02d:00', $h), 'solar_w_m2' => 300.0], range(0, 23));
        self::assertSame('08:00', DashboardService::bestWindow($flat, '08:00')['from']);
    }

    public function testBestWindowIsNullWithoutAForecastOrWithoutSun(): void
    {
        self::assertNull(DashboardService::bestWindow([], '09:00'));
        $dark = array_map(static fn (int $h): array => ['hour' => sprintf('%02d:00', $h), 'solar_w_m2' => 0.0], range(0, 23));
        self::assertNull(DashboardService::bestWindow($dark, '09:00'));
        self::assertNull(DashboardService::bestWindow(self::peakAtNoon(), 'soon'));
        self::assertNull(DashboardService::bestWindow([['hour' => 11], 'x', ['hour' => '11:00', 'solar_w_m2' => '500']], '09:00'));
    }

    public function testBestWindowSkipsBlocksWithAMissingHour(): void
    {
        $gappy = [['hour' => '10:00', 'solar_w_m2' => 900.0], ['hour' => '12:00', 'solar_w_m2' => 300.0], ['hour' => '13:00', 'solar_w_m2' => 300.0]];
        self::assertSame(['from' => '12:00', 'to' => '14:00', 'avg_w_m2' => 300, 'reason' => 'most sun'], DashboardService::bestWindow($gappy, '09:00'));
    }
}
