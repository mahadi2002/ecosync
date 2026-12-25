<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\OccupancyRepository;
use App\Repositories\ZoneRepository;

/** SCRUM-65: the zones API's occupied flag follows the occupancy log at the simulated time. */
final class ZoneOccupancyTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        $this->pdo()->exec('DELETE FROM occupancy_log');
        $this->pdo()->exec('UPDATE zones SET occupied = 0');
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00', running = 0 WHERE id = 1");
    }

    private function zoneId(string $name): int
    {
        return (int) $this->pdo()->query("SELECT id FROM zones WHERE name = '" . $name . "'")->fetchColumn();
    }

    /** @return array<string, bool> zone name => occupied, from the list */
    private function listed(): array
    {
        $out = [];
        foreach ((new ZoneRepository($this->pdo()))->findAllWithDeviceCount() as $zone) {
            $out[(string) $zone['name']] = $zone['occupied'];
        }
        return $out;
    }

    private function one(string $name): bool
    {
        $zone = (new ZoneRepository($this->pdo()))->findById($this->zoneId($name));
        self::assertNotNull($zone);
        return $zone['occupied'];
    }

    public function testQrCheckInAtSimTimeShowsOccupied(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00' WHERE id = 1");
        (new OccupancyRepository($pdo))->checkIn($this->zoneId('Room 302'), true, '2000-01-01 00:00:00');

        self::assertTrue($this->listed()['Room 302']);
        self::assertTrue($this->one('Room 302'));
        self::assertFalse($this->listed()['Room 301']);
    }

    public function testExpiredCheckInShowsFree(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Room 301'"); // stale flag
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 1, 'QR', '2026-12-21 09:00:00' FROM zones WHERE name = 'Room 301'");
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 0, 'SCENARIO', '2026-12-21 10:00:00' FROM zones WHERE name = 'Room 301'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 10:30:00' WHERE id = 1");

        self::assertFalse($this->listed()['Room 301']);
        self::assertFalse($this->one('Room 301'));
    }

    public function testCheckInInTheSimFutureShowsFree(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Lab 4'"); // stale flag
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 1, 'QR', '2026-12-21 12:00:00' FROM zones WHERE name = 'Lab 4'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 09:00:00' WHERE id = 1");

        self::assertFalse($this->listed()['Lab 4']);
        self::assertFalse($this->one('Lab 4'));
    }

    public function testWithoutASimulationClockUsesTheZoneFlag(): void
    {
        $pdo = $this->pdo();
        $saved = $pdo->query('SELECT id, scenario_id, sim_time, speed, running, last_tick_real FROM sim_state WHERE id = 1')->fetch();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Lab 4'");
        $pdo->exec('DELETE FROM sim_state WHERE id = 1');
        try {
            self::assertTrue($this->listed()['Lab 4']);
            self::assertTrue($this->one('Lab 4'));
        } finally {
            $pdo->prepare('INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(array_values($saved));
        }
    }
}
