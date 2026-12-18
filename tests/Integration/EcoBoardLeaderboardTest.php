<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Services\EcoBoardService;
use DateTimeImmutable;

/**
 * SCRUM-86: the greenest-rooms leaderboard on the public Eco Board, worked out from
 * energy_readings and occupancy_log on the simulated day (2026-12-21, seed clock at 12:00).
 */
final class EcoBoardLeaderboardTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM energy_readings');
        $this->pdo()->exec('DELETE FROM occupancy_log');
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 12:00:00' WHERE id = 1");
    }

    private function board(): array
    {
        return (new EcoBoardService(new DashboardRepository($this->pdo())))
            ->build(new DateTimeImmutable(self::DAY . ' 12:00:00'));
    }

    private function deviceOf(int $zoneId): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE zone_id = ? ORDER BY id LIMIT 1');
        $stmt->execute([$zoneId]);
        return (int) $stmt->fetchColumn();
    }

    /** One reading per minute, from $start for $minutes minutes, at $watts. */
    private function readings(int $zoneId, string $start, int $minutes, int $watts): void
    {
        $stmt = $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)');
        $at = new DateTimeImmutable($start);
        for ($i = 0; $i < $minutes; $i++) {
            $stmt->execute([$this->deviceOf($zoneId), $watts, $at->modify("+$i minutes")->format('Y-m-d H:i:s')]);
        }
    }

    private function occupancy(int $zoneId, string $at, int $occupied): void
    {
        $stmt = $this->pdo()->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SCENARIO', ?)");
        $stmt->execute([$zoneId, $occupied, $at]);
    }

    public function testRanksHandCalculatedScoresInOrder(): void
    {
        // Room 301: 1000 W for 240 min = 4.0 kWh; occupied 08:00-12:00 = 240 min -> 4.0 / 4 h = 1.00
        $this->readings(1, self::DAY . ' 08:00:00', 240, 1000);
        $this->occupancy(1, self::DAY . ' 08:00:00', 1);

        // Room 302: 2000 W for 120 min = 4.0 kWh; occupied 09:00-11:00 = 120 min -> 4.0 / 2 h = 2.00
        $this->readings(2, self::DAY . ' 10:00:00', 120, 2000);
        $this->occupancy(2, self::DAY . ' 09:00:00', 1);
        $this->occupancy(2, self::DAY . ' 11:00:00', 0);

        // Lab 4: 600 W for 60 min = 0.6 kWh; occupied 08:00-11:00 = 180 min -> 0.6 / 3 h = 0.20
        $this->readings(3, self::DAY . ' 08:00:00', 60, 600);
        $this->occupancy(3, self::DAY . ' 08:00:00', 1);
        $this->occupancy(3, self::DAY . ' 11:00:00', 0);

        // Faculty Office: 5 kWh but only 30 min occupied, so it is not ranked.
        $this->readings(4, self::DAY . ' 10:00:00', 30, 10000);
        $this->occupancy(4, self::DAY . ' 10:00:00', 1);
        $this->occupancy(4, self::DAY . ' 10:30:00', 0);

        self::assertSame([
            ['rank' => 1, 'zone' => 'Lab 4', 'kwh_per_occupied_hour' => 0.2],
            ['rank' => 2, 'zone' => 'Room 301', 'kwh_per_occupied_hour' => 1.0],
            ['rank' => 3, 'zone' => 'Room 302', 'kwh_per_occupied_hour' => 2.0],
        ], $this->board()['leaderboard']);
    }

    public function testZoneOccupiedUnderAnHourIsNotRanked(): void
    {
        $this->readings(4, self::DAY . ' 10:00:00', 30, 100);
        $this->occupancy(4, self::DAY . ' 10:00:00', 1);
        $this->occupancy(4, self::DAY . ' 10:30:00', 0);

        self::assertSame([], $this->board()['leaderboard']);
    }

    public function testOccupancyStartedBeforeNowCountsOnlyUpToSimulatedNow(): void
    {
        // Occupied since yesterday evening and still occupied at 12:00. The day so far is 720 minutes.
        // 1000 W for 600 minutes from 00:00 = 10 kWh, so 10 / 12 h = 0.83. Counting to midnight
        // would give 10 / 24 = 0.42. The row at 13:00 is in the future and must not count either.
        $this->occupancy(1, '2026-12-20 23:00:00', 1);
        $this->occupancy(1, self::DAY . ' 13:00:00', 0);
        $this->readings(1, self::DAY . ' 00:00:00', 600, 1000);

        self::assertSame(
            [['rank' => 1, 'zone' => 'Room 301', 'kwh_per_occupied_hour' => 0.83]],
            $this->board()['leaderboard']
        );
    }

    public function testEmptyDayGivesAnEmptyLeaderboard(): void
    {
        self::assertSame([], $this->board()['leaderboard']);
    }

    public function testLeaderboardNamesZonesOnlyNoDevicesNoSecrets(): void
    {
        $this->readings(1, self::DAY . ' 08:00:00', 240, 1000);
        $this->occupancy(1, self::DAY . ' 08:00:00', 1);
        $board = $this->board();
        $json = json_encode($board, JSON_THROW_ON_ERROR);

        self::assertNotEmpty($board['leaderboard']);
        foreach ($board['leaderboard'] as $entry) {
            self::assertSame(['rank', 'zone', 'kwh_per_occupied_hour'], array_keys($entry));
        }
        $deviceNames = $this->pdo()->query('SELECT name FROM devices')->fetchAll(\PDO::FETCH_COLUMN);
        $secrets = [
            ...$deviceNames,
            ...$this->pdo()->query('SELECT email FROM users')->fetchAll(\PDO::FETCH_COLUMN),
            ...$this->pdo()->query('SELECT qr_token FROM zones')->fetchAll(\PDO::FETCH_COLUMN),
        ];
        foreach ($secrets as $secret) {
            self::assertStringNotContainsStringIgnoringCase((string) $secret, $json);
        }
    }
}
