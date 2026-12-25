<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\OccupancyRepository;
use App\Repositories\SimulationRepository;

/** SCRUM-24: the dashboard's occupied flag follows the scenario and QR check-ins at the simulated time. */
final class DashboardOccupancyTest extends DatabaseTestCase
{
    protected function tearDown(): void
    {
        // Each test starts from the seed clock and no occupancy rows.
        $this->pdo()->exec('DELETE FROM occupancy_log');
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00', running = 0 WHERE id = 1");
    }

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

    public function testQrCheckInWhilePausedShowsOnTheNextLoad(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00', running = 0 WHERE id = 1");
        $zoneId = (int) $pdo->query("SELECT id FROM zones WHERE name = 'Room 302'")->fetchColumn();
        $qr = new OccupancyRepository($pdo);

        $qr->checkIn($zoneId, true, '2000-01-01 00:00:00');
        self::assertSame(1, $this->occupied()['Room 302']);

        $qr->checkIn($zoneId, false, '2000-01-01 00:00:00');
        self::assertSame(0, $this->occupied()['Room 302'], 'a later row at the same simulated time wins');
    }

    public function testMatchesWhatTheSimulationReads(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 1, 'SCENARIO', '2026-12-21 09:00:00' FROM zones WHERE name IN ('Room 301', 'Lab 4')");
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
                    SELECT id, 0, 'QR', '2026-12-21 09:00:00' FROM zones WHERE name = 'Lab 4'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 09:30:00' WHERE id = 1");

        $simulation = array_map('intval', (new SimulationRepository($pdo))->occupancyAt('2026-12-21 09:30:00'));
        $dashboard = $this->occupied();
        ksort($simulation);
        ksort($dashboard);
        self::assertSame($simulation, $dashboard);
        self::assertSame(['Faculty Office' => 0, 'Lab 4' => 0, 'Parking EV Bay' => 0, 'Room 301' => 1, 'Room 302' => 0], $dashboard);
    }

    public function testWithoutASimulationClockUsesTheZoneFlag(): void
    {
        $pdo = $this->pdo();
        $saved = $pdo->query('SELECT id, scenario_id, sim_time, speed, running, last_tick_real FROM sim_state WHERE id = 1')->fetch();
        $pdo->exec("UPDATE zones SET occupied = 1 WHERE name = 'Lab 4'");
        $pdo->exec('DELETE FROM sim_state WHERE id = 1');
        try {
            self::assertSame(1, $this->occupied()['Lab 4']);
        } finally {
            $pdo->prepare('INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(array_values($saved));
        }
    }
}
