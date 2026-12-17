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

        $repo->checkIn($zoneId, true, '2026-12-21 09:05:00');

        $zone = $pdo->query("SELECT occupied, last_occupied_at FROM zones WHERE id = $zoneId")->fetch();
        self::assertSame(1, (int) $zone['occupied']);
        self::assertNotNull($zone['last_occupied_at']);
        $log = $pdo->query("SELECT occupied, source, sim_time FROM occupancy_log WHERE zone_id = $zoneId ORDER BY id DESC LIMIT 1")->fetch();
        self::assertSame(['occupied' => 1, 'source' => 'QR', 'sim_time' => '2026-12-21 09:05:00'], [
            'occupied' => (int) $log['occupied'], 'source' => $log['source'], 'sim_time' => $log['sim_time'],
        ]);
        // The simulation sees the check-in.
        self::assertTrue((new SimulationRepository($pdo))->occupancyAt('2026-12-21 09:10:00')['Room 302']);

        $repo->checkIn($zoneId, false, '2026-12-21 10:00:00');
        self::assertSame(0, (int) $pdo->query("SELECT occupied FROM zones WHERE id = $zoneId")->fetchColumn());
        self::assertFalse((new SimulationRepository($pdo))->occupancyAt('2026-12-21 10:00:00')['Room 302']);
    }
}
