<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\SimulationRepository;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use DateTimeImmutable;

/**
 * SCRUM-110: the scenario files name zones and devices of the default site (UIU campus). With a
 * second site that has a "Room 301" and an "AC-301" of its own, all three scenario days still
 * load, and their rows land on the UIU rows only.
 */
final class SiteScenarioTest extends DatabaseTestCase
{
    private const DAYS = ['uiu-weekday.csv', 'uiu-exam-week.csv', 'uiu-holiday.csv'];

    private int $twinRoom = 0;
    private int $twinAc = 0;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM devices WHERE zone_id > 5');
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec("INSERT INTO sites (name, type) VALUES ('Twin building', 'OFFICE_BUILDING')");
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO floors (site_id, label, sort_order) VALUES ($site, 'Level 3', 3)");
        $floor = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO units (floor_id, site_id, name, type) VALUES ($floor, $site, 'Suite 3', 'OFFICE')");
        $unit = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, unit_id, name, floor, type, qr_token) VALUES ($site, $unit, 'Room 301', '3', 'CLASSROOM', REPEAT('t', 32))");
        $this->twinRoom = (int) $pdo->lastInsertId();
        // ON with a 1 W rating: a scenario reading (hundreds of watts) on it would show at once.
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES ({$this->twinRoom}, 'AC-301', 'HVAC', 1, 'ON')");
        $this->twinAc = (int) $pdo->lastInsertId();
    }

    private function engine(): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-17 10:00:00.000'),
        );
    }

    private function rows(string $sql): int
    {
        return (int) $this->pdo()->query($sql)->fetchColumn();
    }

    public function testAllThreeScenarioDaysLoadAndTouchOnlyTheDefaultSite(): void
    {
        foreach (self::DAYS as $file) {
            $id = $this->rows('SELECT id FROM scenarios WHERE csv_path = ' . $this->pdo()->quote($file));
            self::assertGreaterThan(0, $id, $file);
            $this->engine()->reset($id);
            $events = 0;
            for ($i = 0; $i < 6; $i++) {
                $events += count($this->engine()->step(240)['events']); // 6 x 4 hours = the whole day
            }

            self::assertGreaterThan(0, $events, "$file: rows applied");
            self::assertGreaterThan(0, $this->rows("SELECT COUNT(*) FROM occupancy_log WHERE zone_id = 1 AND source = 'SCENARIO'"), "$file: UIU Room 301");
            self::assertSame(0, $this->rows("SELECT COUNT(*) FROM occupancy_log WHERE zone_id = {$this->twinRoom}"), "$file: the twin room has no scenario rows");
            self::assertLessThanOrEqual(1, $this->rows("SELECT COALESCE(MAX(watts), 0) FROM energy_readings WHERE device_id = {$this->twinAc}"),
                "$file: the twin AC gets no scenario watts");
            $state = $this->engine()->state();
            self::assertSame(['Room 301', 'Room 302', 'Lab 4', 'Faculty Office', 'Parking EV Bay'], array_keys($state['occupancy']), "$file: occupancy names the UIU zones");
        }
        $this->engine()->reset(1);
    }

    public function testSensorReadingsOfTheTwinDoNotSilenceTheScenario(): void
    {
        $this->pdo()->exec("UPDATE zones SET sensor_seen_at = '2026-12-17 10:00:00' WHERE id = {$this->twinRoom}");
        $sensored = (new SimulationRepository($this->pdo()))->sensored('2026-12-17 09:55:00');
        $this->pdo()->exec("UPDATE zones SET sensor_seen_at = NULL WHERE id = {$this->twinRoom}");

        self::assertSame([], $sensored['zones'], 'a sensor in another site does not stand in for UIU Room 301');
    }
}
