<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\AlertRepository;
use App\Services\AlertService;
use PDO;

/** SCRUM-91: ANOMALY alerts compare a device with its own normal use. */
final class AnomalyAlertTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';
    private const YESTERDAY = '2026-12-20';

    protected function setUp(): void
    {
        foreach (['alerts', 'energy_readings', 'occupancy_log', 'device_state_log', 'external_cache'] as $table) {
            $this->pdo()->exec("DELETE FROM $table");
        }
        $this->pdo()->exec("UPDATE devices SET state = 'OFF'");
    }

    private function service(?PDO $pdo = null): AlertService
    {
        $pdo ??= $this->pdo();
        return new AlertService(new AlertRepository($pdo));
    }

    private function on(string $name): int
    {
        $this->pdo()->prepare("UPDATE devices SET state = 'ON' WHERE name = ?")->execute([$name]);
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function occupancy(int $zoneId, int $occupied, string $at): void
    {
        $this->pdo()->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SCENARIO', ?)")
            ->execute([$zoneId, $occupied, $at]);
    }

    private function reading(int $deviceId, float $watts, string $at): void
    {
        $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
            ->execute([$deviceId, $watts, $at]);
    }

    /** @return list<string> messages of the ANOMALY alerts */
    private function anomalies(): array
    {
        return $this->pdo()->query("SELECT message FROM alerts WHERE type = 'ANOMALY' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    }

    /** AC-Lab4 drew $usual W at 14:00-14:59 yesterday; today its last readings are $today. */
    private function acLab4(float $usual, array $today): int
    {
        $id = $this->on('AC-Lab4');
        $this->occupancy(3, 1, self::DAY . ' 08:00:00');
        foreach ([0, 20, 40] as $m) {
            $this->reading($id, $usual, sprintf('%s 14:%02d:00', self::YESTERDAY, $m));
        }
        foreach ($today as $i => $watts) {
            $this->reading($id, $watts, sprintf('%s 14:%02d:00', self::DAY, $i + 1));
        }
        return $id;
    }

    public function testAProjectorLeftOnOvernightInAnEmptyRoomIsAnAnomaly(): void
    {
        $id = $this->on('Projector-301');
        $this->occupancy(1, 0, self::DAY . ' 18:00:00');
        $this->reading($id, 290, self::DAY . ' 18:00:00');

        self::assertSame(0, $this->countAfter(self::DAY . ' 22:30:00'), 'not night yet');
        $this->service()->scan(self::DAY . ' 23:30:00');

        self::assertSame(['Projector-301 has been on overnight in an empty room (Room 301)'], $this->anomalies());
        $alert = $this->pdo()->query("SELECT severity, sim_time FROM alerts WHERE type = 'ANOMALY'")->fetch();
        self::assertSame(['WARNING', self::DAY . ' 23:30:00'], [$alert['severity'], $alert['sim_time']]);
    }

    public function testAnEvChargingOrAnIdleDeviceOvernightIsNotAnAnomaly(): void
    {
        $id = $this->on('EV-Charger-1');
        $this->occupancy(5, 0, self::DAY . ' 18:00:00');
        $this->service()->scan(self::DAY . ' 23:30:00');
        $this->reading($id, 6800, self::DAY . ' 23:31:00');
        $this->service()->scan(self::DAY . ' 23:31:00');
        self::assertSame([], $this->anomalies(), 'an EV charging overnight is not waste');

        $projector = $this->on('Projector-301');
        $this->occupancy(1, 0, self::DAY . ' 18:00:00');
        $this->reading($projector, 0, self::DAY . ' 23:32:00');
        $this->service()->scan(self::DAY . ' 23:32:00');
        self::assertSame([], $this->anomalies(), 'on at 0 W draws nothing');
    }

    public function testARoomUsedInTheLastHourIsNotAnOvernightAnomaly(): void
    {
        $this->reading($this->on('Projector-301'), 290, self::DAY . ' 18:00:00');
        $this->occupancy(1, 1, self::DAY . ' 22:50:00');
        $this->occupancy(1, 0, self::DAY . ' 23:10:00');

        $this->service()->scan(self::DAY . ' 23:30:00');

        self::assertSame([], $this->anomalies(), 'empty for 20 minutes only');
    }

    public function testThreeReadingsInARowWellAboveUsualAreAnAnomaly(): void
    {
        $this->acLab4(1400, [2240, 2240, 2240]); // 1.6 x usual

        $this->service()->scan(self::DAY . ' 14:03:00');

        self::assertSame(['AC-Lab4 is drawing 2.24 kW, usually 1.40 kW at this hour'], $this->anomalies());
    }

    public function testADeviceItsScheduleHasJustSwitchedOnIsNoSpike(): void
    {
        $id = $this->acLab4(1400, [2240, 2240, 2240]);
        $log = $this->pdo()->prepare("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES (?, 'OFF', 'ON', ?, ?)");
        $log->execute([$id, 'SCHEDULE', self::DAY . ' 14:00:00']);
        $this->service()->scan(self::DAY . ' 14:03:00');
        self::assertSame([], $this->anomalies(), 'the AC has just started its work');

        $this->pdo()->exec("UPDATE device_state_log SET source = 'MANUAL'");
        $this->service()->scan(self::DAY . ' 14:03:00');
        self::assertCount(1, $this->anomalies(), 'switched on by hand it is compared at once');
    }

    /** A comfort rule that switches an AC on again and again kept it out of the check for good when it had an hour to settle. */
    public function testADeviceItsRuleSwitchedOnFifteenMinutesAgoIsCompared(): void
    {
        $id = $this->acLab4(1400, array_fill(0, 15, 2240));
        $this->pdo()->prepare("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES (?, 'OFF', 'ON', 'COMFORT', ?)")
            ->execute([$id, self::DAY . ' 14:00:00']);
        $this->service()->scan(self::DAY . ' 14:14:00');
        self::assertSame([], $this->anomalies(), 'still settling');
        $this->service()->scan(self::DAY . ' 14:15:00');
        self::assertCount(1, $this->anomalies());
    }

    public function testALightLeftOnForAMinuteAtMidnightIsNotLeftOnOvernight(): void
    {
        $id = $this->on('Projector-301');
        $this->reading($id, 290, self::DAY . ' 00:01:00');
        $this->service()->scan(self::DAY . ' 00:01:00');
        self::assertSame([], $this->anomalies(), 'the empty-room rule has not had its turn');
        $this->service()->scan(self::DAY . ' 01:00:00');
        self::assertCount(1, $this->anomalies());
    }

    public function testTwoHighReadingsOrOneNormalAmongThemIsNot(): void
    {
        $this->acLab4(1400, [2240, 2240]);
        $this->service()->scan(self::DAY . ' 14:02:00');
        self::assertSame([], $this->anomalies(), 'only 2 in a row');

        $this->reading($this->on('AC-Lab4'), 1500, self::DAY . ' 14:03:00');
        $this->service()->scan(self::DAY . ' 14:03:00');
        self::assertSame([], $this->anomalies(), 'the newest one is normal');
    }

    public function testWithoutAnEarlierDayThereIsNoSpikeCheck(): void
    {
        $id = $this->on('AC-Lab4');
        $this->occupancy(3, 1, self::DAY . ' 08:00:00');
        foreach ([1, 2, 3] as $m) {
            $this->reading($id, 9000, sprintf('%s 14:%02d:00', self::DAY, $m));
        }

        $this->service()->scan(self::DAY . ' 14:03:00');

        self::assertSame([], $this->anomalies());
    }

    public function testSafetyCriticalDevicesNeverRaiseAnAnomaly(): void
    {
        $rack = $this->on('Server Rack');
        $this->occupancy(3, 0, self::DAY . ' 18:00:00');
        foreach ([0, 20, 40] as $m) {
            $this->reading($rack, 1000, sprintf('%s 23:%02d:00', self::YESTERDAY, $m));
        }
        foreach ([1, 2, 3] as $m) {
            $this->reading($rack, 3000, sprintf('%s 23:%02d:00', self::DAY, $m));
        }

        $this->service()->scan(self::DAY . ' 23:03:00');

        self::assertSame([], $this->anomalies(), 'on all night and drawing 3 times its usual');
    }

    public function testOneAnomalyPerDevicePerDayEvenAfterItIsRead(): void
    {
        $this->reading($this->on('Projector-301'), 290, self::DAY . ' 18:00:00');
        $this->occupancy(1, 0, self::DAY . ' 18:00:00');
        $this->service()->scan(self::DAY . ' 23:30:00');
        $this->service()->scan(self::DAY . ' 23:45:00');
        self::assertCount(1, $this->anomalies(), 'a second tick adds nothing');

        $this->pdo()->exec('UPDATE alerts SET is_read = 1');
        $this->service()->scan(self::DAY . ' 23:59:00');
        self::assertCount(1, $this->anomalies(), 'still one that day');

        $this->service()->scan('2026-12-22 02:00:00');
        self::assertCount(2, $this->anomalies(), 'the next night counts again');
    }

    /** AC 5: the baseline and the latest readings are one query each for all devices. */
    public function testTheQueriesDoNotGrowWithTheNumberOfDevices(): void
    {
        $this->acLab4(1400, [1400, 1400, 1400]);
        $one = $this->queriesDuringScan(self::DAY . ' 14:03:00');

        foreach (['Lights-301', 'AC-301', 'Projector-301', 'Lights-Lab4', 'PCs-Lab4', 'AC-Faculty', 'Lights-Faculty'] as $name) {
            $id = $this->on($name);
            $this->reading($id, 100, self::YESTERDAY . ' 14:10:00');
            $this->reading($id, 100, self::DAY . ' 14:02:00');
        }
        self::assertSame($one, $this->queriesDuringScan(self::DAY . ' 14:03:00'));
    }

    private function countAfter(string $simTime): int
    {
        $this->service()->scan($simTime);
        return count($this->anomalies());
    }

    private function queriesDuringScan(string $simTime): int
    {
        $pdo = new class (
            sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
        ) extends PDO {
            public int $count = 0;

            public function __construct(string $dsn, string $user, string $pass)
            {
                parent::__construct($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
            }

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                // reads only: each new alert adds one INSERT, by design
                $this->count += str_starts_with(ltrim($query), 'INSERT') ? 0 : 1;
                return parent::prepare($query, $options);
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                $this->count++;
                return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
            }
        };
        $this->pdo()->exec('DELETE FROM alerts');
        $this->service($pdo)->scan($simTime);
        $this->pdo()->exec('DELETE FROM alerts');
        return $pdo->count;
    }
}
