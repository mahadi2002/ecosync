<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Repositories\SimulationRepository;
use App\Simulation\RuleRunner;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use DateTimeImmutable;

/** SCRUM-29: the simulated clock against the seeded UIU weekday scenario. */
final class SimulationEngineTest extends DatabaseTestCase
{
    private DateTimeImmutable $now;
    /** @var list<string> */
    private array $ruleCalls = [];

    private function engine(): SimulationEngine
    {
        $calls = &$this->ruleCalls;
        $rules = new class ($calls) implements RuleRunner {
            /** @param list<string> $calls */
            public function __construct(private array &$calls)
            {
            }

            public function run(DateTimeImmutable $simTime): array
            {
                $this->calls[] = $simTime->format('H:i:s');
                return [];
            }
        };
        return new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            $rules,
            fn (): DateTimeImmutable => $this->now,
        );
    }

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-12-17 10:00:00.000');
        $this->ruleCalls = [];
        $this->engine()->reset();
    }

    private function wait(float $seconds): void
    {
        $this->now = $this->now->modify(sprintf('+%d milliseconds', (int) round($seconds * 1000)));
    }

    private function rows(string $sql): int
    {
        return (int) $this->pdo()->query($sql)->fetchColumn();
    }

    public function testResetStartsPausedAtMidnight(): void
    {
        $state = $this->engine()->state();

        self::assertSame('2026-12-21 00:00:00', $state['sim_time']);
        self::assertFalse($state['running']);
        self::assertSame('UIU weekday', $state['scenario']['name']);
    }

    public function testABigStepRunsTheRulesOnEveryQuarterHour(): void
    {
        $engine = $this->engine();
        $engine->step(20); // 00:20
        $this->ruleCalls = [];
        $state = $engine->step(45);
        self::assertSame(['00:30:00', '00:45:00', '01:00:00', '01:05:00'], $this->ruleCalls);
        self::assertSame('2026-12-21 01:05:00', $state['sim_time']);
        self::assertTrue($state['moved']);

        $this->ruleCalls = [];
        $engine->step(15);
        self::assertSame(['01:20:00'], $this->ruleCalls, 'a step of 15 minutes or less stays one move');
    }

    public function testEventsOfEveryPassComeBackAndTheDayEndsOnce(): void
    {
        $engine = $this->engine();
        $engine->step(240);
        $engine->step(240);
        $state = $engine->step(240); // 08:00 to 12:00
        self::assertContains('08:30', array_column($state['events'], 'time'));
        self::assertContains('10:00', array_column($state['events'], 'time'));
        $engine->step(240);
        $engine->step(240);
        $this->ruleCalls = [];
        $state = $engine->step(240);
        self::assertTrue($state['day_over']);
        self::assertCount(16, $this->ruleCalls);
        self::assertSame('23:59:59', end($this->ruleCalls));
    }

    public function testTickDoesNothingWhilePaused(): void
    {
        $this->wait(3);
        $state = $this->engine()->tick();

        self::assertSame('2026-12-21 00:00:00', $state['sim_time']);
        self::assertSame([], $this->ruleCalls);
    }

    public function testTickMovesRealSecondsTimesSpeed(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->wait(2.5);

        $state = $engine->tick();

        self::assertSame('2026-12-21 00:02:30', $state['sim_time']);
        self::assertSame(['00:02:30'], $this->ruleCalls);
        // the 00:00 rows: 4 zones empty, plus Server Rack and Network Switch readings (both ON in the seed)
        self::assertSame(5, $this->rows('SELECT COUNT(*) FROM occupancy_log'));
        // plus one reading per ON device per minute stepped (00:00, 00:01, 00:02 x 7 devices, SCRUM-37);
        // the two scenario readings at 00:00 replace their devices' minute-0 readings
        self::assertSame(24, $this->rows('SELECT COUNT(*) FROM energy_readings'));
    }

    public function testABrowserTickCountsAtMostFiveRealSeconds(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->wait(60); // the tab slept for a minute

        $state = $engine->tick();

        self::assertSame('2026-12-21 00:05:00', $state['sim_time'], '5 s x 60, not 60 s x 60');
    }

    public function testACronTickCatchesUpTheLastMinuteWithNoDashboardOpen(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->wait(60);

        $state = $engine->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);

        self::assertSame('2026-12-21 01:00:00', $state['sim_time']);
        self::assertTrue($state['running']);
        self::assertSame(['00:15:00', '00:30:00', '00:45:00', '01:00:00'], $this->ruleCalls, 'the rules run on every quarter hour on the way');
    }

    public function testACronTickAfterABrowserTickDoesNotCountTheSameSecondsTwice(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->wait(2);
        $engine->tick(); // a dashboard: 00:02:00
        $this->wait(58);

        $state = $engine->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);

        self::assertSame('2026-12-21 01:00:00', $state['sim_time'], '2 s + 58 s, each counted once');
    }

    public function testACronTickCountsAtMostTwoMinutes(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(10);
        $engine->play();
        $this->wait(600); // cron stopped for ten minutes

        $state = $engine->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);

        self::assertSame('2026-12-21 00:20:00', $state['sim_time'], '120 s x 10');
    }

    public function testACronTickDoesNothingWhilePaused(): void
    {
        $this->wait(60);

        $state = $this->engine()->tick(SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK);

        self::assertSame('2026-12-21 00:00:00', $state['sim_time']);
        self::assertSame([], $this->ruleCalls);
    }

    public function testRowsAreNeverAppliedTwice(): void
    {
        $engine = $this->engine();
        $engine->step(30);
        $engine->step(30);
        $engine->step(30);

        self::assertSame(5, $this->rows('SELECT COUNT(*) FROM occupancy_log'));
        // 91 minutes (00:00 to 01:30) x 7 ON devices; applying rows twice would not change it
        self::assertSame(728, $this->rows('SELECT COUNT(*) FROM energy_readings'));
    }

    public function testRowIsAppliedWhenTheClockReachesItsMinute(): void
    {
        $engine = $this->engine();
        $engine->step(240);
        $engine->step(240);
        $engine->step(29); // 08:29
        $before = $engine->state()['occupancy']['Room 301'];
        $state = $engine->step(1);  // 08:30

        self::assertFalse($before);
        self::assertTrue($state['occupancy']['Room 301']);
        self::assertTrue($state['occupancy']['Lab 4']);
        self::assertFalse($state['occupancy']['Faculty Office']);
    }

    public function testReadingsForDevicesThatAreOffAreNotStored(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Server Rack'");
        $this->engine()->step(1);

        self::assertSame(0, $this->rows(
            "SELECT COUNT(*) FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'Server Rack'"
        ));
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name = 'Server Rack'");
    }

    public function testLongGapIsCapped(): void
    {
        $engine = $this->engine();
        $engine->setSpeed(60);
        $engine->play();
        $this->wait(600); // the tab slept for 10 minutes

        $state = $engine->tick();

        self::assertSame('2026-12-21 00:05:00', $state['sim_time']); // 5 s x 60
    }

    public function testClockStopsAtTheEndOfTheDay(): void
    {
        $engine = $this->engine();
        for ($i = 0; $i < 6; $i++) {
            $state = $engine->step(240);
        }

        self::assertSame('2026-12-21 23:59:59', $state['sim_time']);
        self::assertTrue($state['day_over']);
        self::assertFalse($state['running']);

        $this->expectException(ConflictException::class);
        $engine->play();
    }

    public function testResetClearsTheReplay(): void
    {
        $engine = $this->engine();
        $engine->step(240);
        $engine->step(240);
        self::assertGreaterThan(0, $this->rows('SELECT COUNT(*) FROM energy_readings'));

        $engine->reset();

        self::assertSame(0, $this->rows('SELECT COUNT(*) FROM energy_readings'));
        self::assertSame(0, $this->rows("SELECT COUNT(*) FROM occupancy_log WHERE source = 'SCENARIO'"));
    }

    public function testResetKeepsQrCheckIns(): void
    {
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (1, 1, 'QR', '2026-12-21 09:00:00')");
        $this->engine()->reset();

        self::assertSame(1, $this->rows("SELECT COUNT(*) FROM occupancy_log WHERE source = 'QR'"));
        $this->pdo()->exec("DELETE FROM occupancy_log WHERE source = 'QR'");
    }

    /** @return array<string, array{mixed}> */
    public static function badSpeeds(): array
    {
        return ['5' => [5], 'string' => ['60'], 'null' => [null], 'zero' => [0]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badSpeeds')]
    public function testOnlySpeeds1And10And60(mixed $speed): void
    {
        $this->expectException(ValidationException::class);
        $this->engine()->setSpeed($speed);
    }

    public function testStepMinutesAreChecked(): void
    {
        $this->expectException(ValidationException::class);
        $this->engine()->step(0);
    }

    public function testResetToUnknownScenarioIsRefused(): void
    {
        $this->expectException(ValidationException::class);
        $this->engine()->reset(999);
    }

    /** A replay is the same day again: a schedule's switch-off acts in every replay, not only in the first. */
    public function testAResetDayPlaysTheSameWithSchedules(): void
    {
        $pdo = $this->pdo();
        $id = (int) $pdo->query("SELECT id FROM devices WHERE name = 'Projector-301'")->fetchColumn();
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE id = $id");
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at, enabled)
                    VALUES ($id, 'MON,TUE,WED,THU,FRI,SAT,SUN', '01:00', '02:00', 1)
                    ON DUPLICATE KEY UPDATE days = VALUES(days), on_at = VALUES(on_at), off_at = VALUES(off_at), enabled = 1, handled_until = NULL");
        $play = function () use ($pdo, $id): array {
            $engine = \App\Simulation\SimulationEngineFactory::create($pdo, false);
            $engine->reset();
            for ($i = 0; $i < 12; $i++) {
                $engine->step(15);
            }
            return [
                $pdo->query("SELECT COUNT(*) FROM energy_readings WHERE device_id = $id")->fetchColumn(),
                $pdo->query("SELECT state FROM devices WHERE id = $id")->fetchColumn(),
            ];
        };

        $first = $play();
        self::assertSame('OFF', $first[1]);
        self::assertGreaterThan(0, $first[0]);
        self::assertSame($first, $play(), 'the second replay');
        self::assertGreaterThan(0, (int) $pdo->query("SELECT COUNT(*) FROM device_state_log WHERE device_id = $id AND source = 'SCHEDULE'")->fetchColumn(), 'the history stays');
    }

    public function testAResetInsideAWindowStartsTheDayWithTheDeviceOff(): void
    {
        $pdo = $this->pdo();
        $id = (int) $pdo->query("SELECT id FROM devices WHERE name = 'Projector-301'")->fetchColumn();
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at, enabled)
                    VALUES ($id, 'MON,TUE,WED,THU,FRI,SAT,SUN', '01:00', '02:00', 1)
                    ON DUPLICATE KEY UPDATE days = VALUES(days), on_at = VALUES(on_at), off_at = VALUES(off_at), enabled = 1, handled_until = NULL");
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE id = $id"); // on, as at 01:30

        $engine = \App\Simulation\SimulationEngineFactory::create($pdo, false);
        $engine->reset();
        $engine->step(30);

        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM energy_readings WHERE device_id = $id AND watts > 0")->fetchColumn(), 'no energy before 01:00');
    }

    public function testATickSkipsTheAlertScanWhileAnotherOneRuns(): void
    {
        $pdo = $this->pdo(); // holds the lock, as another dashboard's tick would
        $pdo->exec('DELETE FROM alerts');
        $second = new \PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST') ?: '127.0.0.1', getenv('TEST_DB_PORT') ?: '3306', getenv('TEST_DB_NAME') ?: 'ecosync_test'),
            getenv('TEST_DB_USER') ?: 'root',
            getenv('TEST_DB_PASS') ?: '',
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]
        );
        $pdo->exec("UPDATE devices SET rated_watt = 1 WHERE name = 'Server Rack'"); // every scan has something to raise
        $lock = new SimulationRepository($pdo);
        self::assertTrue($lock->tryScanLock());
        try {
            $engine = \App\Simulation\SimulationEngineFactory::create($second);
            $engine->step(60);
            self::assertSame(0, $this->rows('SELECT COUNT(*) FROM alerts'));
        } finally {
            $lock->releaseScanLock();
        }
        $engine->step(1);
        self::assertGreaterThan(0, $this->rows('SELECT COUNT(*) FROM alerts'), 'the next tick raises them');
        $pdo->exec("UPDATE devices SET rated_watt = 1200 WHERE name = 'Server Rack'");
        $pdo->exec('DELETE FROM alerts');
    }
}
