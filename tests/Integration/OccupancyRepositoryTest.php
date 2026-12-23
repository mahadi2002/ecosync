<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\OccupancyRepository;
use App\Repositories\SimulationRepository;

/** SCRUM-32: QR check-in writes the zone and occupancy_log together. */
final class OccupancyRepositoryTest extends DatabaseTestCase
{
    public function testFindsTheZoneByItsQrToken(): void
    {
        $token = (string) $this->pdo()->query("SELECT qr_token FROM zones WHERE name = 'Lab 4'")->fetchColumn();

        $zone = (new OccupancyRepository($this->pdo()))->findZoneByToken($token);

        self::assertNotNull($zone);
        self::assertSame('Lab 4', $zone['name']);
        self::assertNull((new OccupancyRepository($this->pdo()))->findZoneByToken(str_repeat('0', 32)));
    }

    public function testReadsTheSimulatedClock(): void
    {
        self::assertSame('2026-12-21 00:00:00', (new OccupancyRepository($this->pdo()))->simTime());
    }

    public function testCheckInMarksTheZoneAndLogsAQrRow(): void
    {
        $pdo = $this->pdo();
        $zoneId = (int) $pdo->query("SELECT id FROM zones WHERE name = 'Room 302'")->fetchColumn();
        $repo = new OccupancyRepository($pdo);

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 09:05:00' WHERE id = 1");
        self::assertSame('2026-12-21 09:05:00', $repo->checkIn($zoneId, true, '2000-01-01 00:00:00'));
        self::assertTrue($repo->occupiedAt($zoneId, '2026-12-21 09:05:00'));
        self::assertNull($repo->occupiedAt($zoneId, '2026-12-21 09:04:59'));

        $zone = $pdo->query("SELECT occupied, last_occupied_at FROM zones WHERE id = $zoneId")->fetch();
        self::assertSame(1, (int) $zone['occupied']);
        self::assertNotNull($zone['last_occupied_at']);
        $log = $pdo->query("SELECT occupied, source, sim_time FROM occupancy_log WHERE zone_id = $zoneId ORDER BY id DESC LIMIT 1")->fetch();
        self::assertSame(['occupied' => 1, 'source' => 'QR', 'sim_time' => '2026-12-21 09:05:00'], [
            'occupied' => (int) $log['occupied'], 'source' => $log['source'], 'sim_time' => $log['sim_time'],
        ]);
        // The simulation sees the check-in.
        self::assertTrue((new SimulationRepository($pdo))->occupancyAt('2026-12-21 09:10:00')['Room 302']);

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 10:00:00' WHERE id = 1");
        $repo->checkIn($zoneId, false, '2000-01-01 00:00:00');
        self::assertSame(0, (int) $pdo->query("SELECT occupied FROM zones WHERE id = $zoneId")->fetchColumn());
        self::assertFalse((new SimulationRepository($pdo))->occupancyAt('2026-12-21 10:00:00')['Room 302']);
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
    }

    public function testCheckInWithoutAClockRowUsesTheFallbackTime(): void
    {
        $pdo = $this->pdo();
        $zoneId = (int) $pdo->query("SELECT id FROM zones WHERE name = 'Room 301'")->fetchColumn();
        $saved = $pdo->query('SELECT * FROM sim_state WHERE id = 1')->fetch();
        $pdo->exec('DELETE FROM sim_state');
        try {
            $repo = new OccupancyRepository($pdo);
            self::assertNull($repo->simTime());
            self::assertSame('2026-12-17 10:00:00', $repo->checkIn($zoneId, true, '2026-12-17 10:00:00'));
        } finally {
            $pdo->prepare('INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute(array_values($saved));
        }
    }

    public function testAScriptWithADoorCodeIsStopped(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM occupancy_log WHERE source = 'QR'");
        $token = (string) $pdo->query("SELECT qr_token FROM zones WHERE qr_token REGEXP '^[A-Za-z0-9]{32}$' ORDER BY id LIMIT 1")->fetchColumn();
        $service = new \App\Services\OccupancyService(new \App\Repositories\OccupancyRepository($pdo));
        try {
            for ($i = 0; $i < \App\Services\OccupancyService::MAX_CHECK_INS_PER_MINUTE; $i++) {
                $service->checkIn($token, $i % 2 === 0);
            }
            $this->expectException(\App\Exceptions\TooManyRequestsException::class);
            $service->checkIn($token, true);
        } finally {
            $pdo->exec("DELETE FROM occupancy_log WHERE source = 'QR'");
        }
    }
}
