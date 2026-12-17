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
}
