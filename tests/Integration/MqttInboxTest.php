<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\SensorRepository;
use App\Services\MqttInbox;
use App\Services\SensorService;
use DateTimeImmutable;
use PDO;
use PDOException;

/** J3-2: the MQTT bridge outlives a lost database connection without losing or doubling a reading. No broker needed. */
final class MqttInboxTest extends DatabaseTestCase
{
    /** @var list<string> */
    private array $log = [];
    private int $connects = 0;
    private bool $down = false;
    private ?PDO $used = null;

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM energy_readings');
        $this->pdo()->exec("DELETE FROM occupancy_log WHERE source = 'SENSOR'");
    }

    private function inbox(): MqttInbox
    {
        return new MqttInbox(
            function (): SensorService {
                $this->connects++;
                if ($this->down) {
                    throw new PDOException('Connection refused', 2002);
                }
                $this->used = new PDO(
                    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
                    (string) getenv('TEST_DB_USER'),
                    (string) getenv('TEST_DB_PASS'),
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
                );
                return new SensorService(new SensorRepository($this->used));
            },
            function (string $line): void {
                $this->log[] = $line;
            },
            function (string $line): void {
                $this->log[] = $line;
            },
        );
    }

    private function cutTheConnection(): void
    {
        self::assertNotNull($this->used);
        $this->pdo()->exec('KILL ' . (int) $this->used->query('SELECT CONNECTION_ID()')->fetchColumn());
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2027-01-05 $time");
    }

    /** @return list<string> "HH:MM watts" of AC-301 */
    private function stored(): array
    {
        return $this->pdo()->query("SELECT CONCAT(DATE_FORMAT(r.sim_time, '%H:%i '), ROUND(r.watts)) FROM energy_readings r JOIN devices d ON d.id = r.device_id
                                    WHERE d.name = 'AC-301' ORDER BY r.sim_time, r.id")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testAReadingSentOverADeadConnectionIsStoredOnANewOne(): void
    {
        $inbox = $this->inbox();
        $inbox->receive("ecosync/AC-301/watts 1000\n", self::at('09:00:10'));
        $inbox->flush(self::at('09:00:10'));
        $this->cutTheConnection();

        $inbox->receive("ecosync/AC-301/watts 1100\n", self::at('09:01:10'));
        @$inbox->flush(self::at('09:01:10'));
        self::assertSame(1, $inbox->waiting(), 'kept, not refused');
        $inbox->flush(self::at('09:01:11'));
        self::assertSame(0, $inbox->waiting(), implode("\n", $this->log));
        self::assertSame(['09:00 1000', '09:01 1100'], $this->stored());
        self::assertSame(2, $this->connects);
    }

    public function testWhileTheDatabaseIsDownReadingsWaitWithTheirOwnTimeAndItIsAskedLessAndLess(): void
    {
        $inbox = $this->inbox();
        $this->down = true;
        $start = self::at('09:00:00');
        for ($second = 0; $second < 300; $second++) { // the bridge wakes every second
            $now = $start->modify("+$second seconds");
            if ($second % 10 === 5) {
                $inbox->receive('ecosync/AC-301/watts ' . (1000 + $second) . "\necosync/Room 301/occupied " . ($second < 150 ? 1 : 0) . "\n", $now);
            }
            $inbox->flush($now);
        }
        self::assertLessThanOrEqual(15, $this->connects, 'not a tight loop');
        self::assertSame(7, $inbox->waiting(), 'one a minute for the device, one a change for the room');

        $this->down = false;
        $inbox->flush($start->modify('+340 seconds'));
        self::assertSame(['09:00 1055', '09:01 1115', '09:02 1175', '09:03 1235', '09:04 1295'], $this->stored());
        self::assertSame(['09:00:05 1', '09:02:35 0'], $this->pdo()->query(
            "SELECT CONCAT(TIME(o.sim_time), ' ', o.occupied) FROM occupancy_log o JOIN zones z ON z.id = o.zone_id WHERE z.name = 'Room 301' AND o.source = 'SENSOR' ORDER BY o.id"
        )->fetchAll(PDO::FETCH_COLUMN));

        // The same minute again, as after a cut half-way: still one row.
        $inbox->receive("ecosync/AC-301/watts 1300\n", self::at('09:04:58'));
        $inbox->flush(self::at('09:06:00'));
        self::assertCount(5, $this->stored());
    }

    public function testAnAnswerFromAWorkingDatabaseIsNotRetriedAndHalfLinesAreJoined(): void
    {
        $inbox = $this->inbox();
        self::assertSame(1, $inbox->receive("ecosync/Nope/watts 5\necosync/AC-3", self::at('09:00:00')));
        self::assertSame(2, $inbox->receive("01/watts 700\ngarbage\n", self::at('09:00:01')));
        $inbox->flush(self::at('09:00:01'));
        self::assertSame(0, $inbox->waiting());
        self::assertSame(['09:00 700'], $this->stored());
        self::assertStringContainsString('refused Nope: No device named Nope', implode("\n", $this->log));
        self::assertStringContainsString('dropped: garbage', implode("\n", $this->log));
    }
}
