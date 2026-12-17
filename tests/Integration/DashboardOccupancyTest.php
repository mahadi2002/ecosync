<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;

/** SCRUM-24: the dashboard's occupied flag follows the scenario and QR check-ins at the simulated time. */
final class DashboardOccupancyTest extends DatabaseTestCase
{
    /** @return array<string, int> zone name => occupied */
    private function occupied(): array
    {
        $out = [];
        foreach ((new DashboardRepository($this->pdo()))->zones() as $zone) {
            $out[(string) $zone['name']] = (int) $zone['occupied'];
        }
        return $out;
    }

    public function testFollowsTheLogAtTheSimulatedTime(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Lab 4'"); // stale flag
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 1, 'SCENARIO', '2026-12-21 09:00:00' FROM zones WHERE name = 'Room 301'");
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 0, 'QR', '2026-12-21 11:00:00' FROM zones WHERE name = 'Room 301'");

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:59:59' WHERE id = 1");
        self::assertSame(0, $this->occupied()['Room 301']);
        self::assertSame(0, $this->occupied()['Lab 4'], 'no log row means empty, as in the simulation');

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 10:00:00' WHERE id = 1");
        self::assertSame(1, $this->occupied()['Room 301']);

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 11:00:00' WHERE id = 1");
        self::assertSame(0, $this->occupied()['Room 301']);
    }

    public function testWithoutASimulationClockUsesTheZoneFlag(): void
    {
        $pdo = $this->pdo();
        $saved = $pdo->query('SELECT * FROM sim_state WHERE id = 1')->fetch();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Lab 4'");
        $pdo->exec('DELETE FROM sim_state');
        try {
            self::assertSame(1, $this->occupied()['Lab 4']);
        } finally {
            $pdo->prepare('INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(array_values($saved));
        }
    }
}
