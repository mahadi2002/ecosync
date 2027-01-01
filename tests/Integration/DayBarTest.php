<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\EnergyFlowService;
use App\Services\SpaceScope;

/** The bar under the menu (api/day.php): ten-minute averages of the place's own day, and the devices that are on now. */
final class DayBarTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 12:10:30', running = 0 WHERE id = 1");
        $pdo->exec('UPDATE sites SET solar_kw = 5, battery_kwh = 0 WHERE id = 1');
        $pdo->exec("DELETE FROM energy_readings WHERE sim_time BETWEEN '2026-12-21 00:00:00' AND '2026-12-21 23:59:59'");
        $pdo->exec("DELETE FROM site_energy_minutes WHERE minute_at BETWEEN '2026-12-21 00:00:00' AND '2026-12-21 23:59:59'");
        $pdo->exec("UPDATE devices SET state = 'OFF'");
        $pdo->exec("INSERT INTO site_energy_minutes (site_id, minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak)
                    VALUES (1, '2026-12-21 12:00:00', 1000, 2000, 1000, 0, 0, 0, 0, 1000, 0, 0),
                           (1, '2026-12-21 12:09:00', 1000, 4000, 1000, 0, 0, 0, 0, 3000, 0, 0),
                           (1, '2026-12-21 12:10:00', 1000, 3000, 1000, 0, 0, 0, 0, 2000, 0, 0),
                           (1, '2026-12-21 12:20:00', 1000, 9000, 1000, 0, 0, 0, 0, 8000, 0, 0)");
    }

    public function testTenMinutesAreOnePointAndTheFutureIsNotShown(): void
    {
        $day = EnergyFlowService::create($this->pdo())->day(SpaceScope::sites([1]));
        self::assertSame('12:10', $day['time']);
        self::assertTrue($day['has_solar']);
        self::assertSame([[72, 3.0, 1.0], [73, 3.0, 1.0]], $day['points']);
    }

    public function testNowIsWhatIsSwitchedOnNow(): void
    {
        $service = EnergyFlowService::create($this->pdo());
        self::assertSame(['load_kw' => 0.0, 'solar_kw' => 0.0], $service->day(SpaceScope::sites([1]))['now']);
        $this->pdo()->exec("UPDATE devices SET state = 'ON', rated_watt = 1500 WHERE name = 'AC-301'");
        self::assertSame(['load_kw' => 1.5, 'solar_kw' => 1.0], $service->day(SpaceScope::sites([1]))['now']);
    }

    public function testNobodySeesAnotherPlace(): void
    {
        $day = EnergyFlowService::create($this->pdo())->day(SpaceScope::sites([]));
        self::assertSame([], $day['points']);
        self::assertSame(['load_kw' => 0.0, 'solar_kw' => 0.0], $day['now']);
    }
}
