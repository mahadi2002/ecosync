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
        self::assertSame(21, $this->rows('SELECT COUNT(*) FROM energy_readings'));
    }

    public function testRowsAreNeverAppliedTwice(): void
    {
        $engine = $this->engine();
        $engine->step(30);
        $engine->step(30);
        $engine->step(30);

        self::assertSame(5, $this->rows('SELECT COUNT(*) FROM occupancy_log'));
        // 91 minutes (00:00 to 01:30) x 7 ON devices; applying rows twice would not change it
        self::assertSame(637, $this->rows('SELECT COUNT(*) FROM energy_readings'));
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
}
