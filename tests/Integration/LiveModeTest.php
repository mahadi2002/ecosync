<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Repositories\AlertRepository;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\AlertService;
use App\Services\DashboardService;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/** CR-001 (SCRUM-98): live mode moves the clock to the real minute, runs the rules, and lets sensors stand in for the scenario. */
final class LiveModeTest extends DatabaseTestCase
{
    private DateTimeImmutable $now;
    /** @var list<array<string, mixed>> */
    private static array $seedDevices = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$pdo !== null) {
            self::$seedDevices = self::$pdo->query('SELECT id, state, override_until FROM devices')->fetchAll();
        }
    }

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'occupancy_log', 'alerts', 'device_state_log'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ?, sensor_seen_at = NULL WHERE id = ?');
        foreach (self::$seedDevices as $d) {
            $restore->execute([$d['state'], $d['override_until'], $d['id']]);
        }
        $pdo->exec('UPDATE zones SET sensor_seen_at = NULL');
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00', running = 0, speed = 1, last_tick_real = NULL");
        $this->now = new DateTimeImmutable('2027-01-05 05:00:20');
    }

    private function engine(bool $live = true): SimulationEngine
    {
        $pdo = $this->pdo();
        return new SimulationEngine(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            SimulationEngineFactory::rules($pdo),
            fn (): DateTimeImmutable => $this->now,
            alerts: new AlertService(new AlertRepository($pdo), new SettingsRepository($pdo)),
            live: $live,
        );
    }

    private function value(string $sql, array $args = []): mixed
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($args);
        return $stmt->fetchColumn();
    }

    public function testMovesToTheCurrentRealMinuteOncePerMinute(): void
    {
        $state = $this->engine()->liveTick();
        self::assertSame('live', $state['mode']);
        self::assertTrue($state['moved']);
        self::assertSame('2027-01-05 05:00:00', $state['sim_time'], 'a new real day starts at 00:00 and moves to this minute');
        self::assertTrue($state['running']);

        $this->now = $this->now->modify('+30 seconds'); // 05:00:50: same minute
        $again = $this->engine()->liveTick();
        self::assertFalse($again['moved']);
        self::assertSame([], $again['rule_decisions']);

        $this->now = $this->now->modify('+15 seconds'); // 05:01:05
        self::assertSame('2027-01-05 05:01:00', $this->engine()->liveTick()['sim_time']);
    }

    public function testAClockPlayedAheadTodayComesBackToTheRealMinute(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2027-01-05 18:00:00'");
        $device = (int) $pdo->query("SELECT id FROM devices WHERE name = 'AC-301'")->fetchColumn();
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($device, 777, '2027-01-05 12:00:00')");
        $state = $this->engine()->liveTick(); // real time 05:00:20
        self::assertSame('2027-01-05 05:00:00', $state['sim_time']);
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM energy_readings WHERE watts = 777')->fetchColumn(), 'the replay ahead of now is dropped');
        $this->now = $this->now->modify('+1 minute');
        self::assertSame('2027-01-05 05:01:00', $this->engine()->liveTick()['sim_time']);
    }

    public function testTheRulesRunOnTheRealClockWithNobodyWatching(): void
    {
        self::assertSame('ON', $this->value("SELECT state FROM devices WHERE name = 'Lights-301'"));
        $this->engine()->liveTick(); // 05:00, Room 301 empty since midnight: well past the 30-minute grace
        self::assertSame('OFF', $this->value("SELECT state FROM devices WHERE name = 'Lights-301'"));
        self::assertSame('RULE', $this->value("SELECT source FROM device_state_log l JOIN devices d ON d.id = l.device_id WHERE d.name = 'Lights-301'"));
    }

    public function testADeviceWithARecentSensorSkipsTheScenario(): void
    {
        $this->now = new DateTimeImmutable('2027-01-05 08:31:10');
        $this->pdo()->prepare("UPDATE devices SET sensor_seen_at = ? WHERE name = 'AC-Lab4'")->execute(['2027-01-05 08:29:00']);
        $this->engine()->liveTick();
        // The scenario says AC-Lab4 drew 1900 W at 08:30; its sensor reports instead, so no 1900 W row.
        self::assertSame(0, (int) $this->value(
            "SELECT COUNT(*) FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'AC-Lab4' AND r.watts = 1900"
        ));
        // A zone without a sensor still follows the scenario: Room 301 fills at 08:30.
        self::assertSame(1, (int) $this->value(
            "SELECT o.occupied FROM occupancy_log o JOIN zones z ON z.id = o.zone_id
             WHERE z.name = 'Room 301' AND o.source = 'SCENARIO' AND o.sim_time = '2027-01-05 08:30:00'"
        ));
    }

    public function testASilentSensorRaisesOneWarningAndTheDashboardShowsTheSource(): void
    {
        $pdo = $this->pdo();
        $pdo->prepare("UPDATE devices SET sensor_seen_at = ? WHERE name = 'AC-301'")->execute(['2027-01-05 04:49:00']); // 11 min ago
        $pdo->prepare("UPDATE devices SET sensor_seen_at = ? WHERE name = 'AC-302'")->execute(['2027-01-05 04:58:00']); // 2 min ago
        $this->engine()->liveTick();
        $this->now = $this->now->modify('+1 minute');
        $this->engine()->liveTick();
        self::assertSame(1, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'SENSOR_SILENT'"));
        self::assertStringContainsString('AC-301', (string) $this->value("SELECT message FROM alerts WHERE type = 'SENSOR_SILENT'"));

        $dashboard = (new DashboardService(new DashboardRepository($pdo), new SettingsRepository($pdo)))->build($this->now);
        $sources = [];
        foreach ($dashboard['zones'] as $zone) {
            foreach ($zone['devices'] as $device) {
                $sources[$device['name']] = $device['source'];
            }
        }
        self::assertSame('SENSOR', $sources['AC-302']);
        self::assertSame('SIMULATED', $sources['AC-301']);
        self::assertSame('SIMULATED', $sources['Lights-301']);
    }

    public function testASilentZoneSensorIsToldApartFromAnother(): void
    {
        $this->pdo()->exec("UPDATE zones SET sensor_seen_at = '2027-01-05 04:00:00' WHERE name IN ('Room 301', 'Room 302')");
        $this->engine()->liveTick();
        self::assertSame(2, (int) $this->value("SELECT COUNT(*) FROM alerts WHERE type = 'SENSOR_SILENT' AND device_id IS NULL"));
    }

    public function testNobodyCanPlayPauseStepOrResetTheLiveClock(): void
    {
        $engine = $this->engine();
        foreach ([
            fn () => $engine->play(),
            fn () => $engine->pause(),
            fn () => $engine->setSpeed(10),
            fn () => $engine->step(15),
            fn () => $engine->reset(),
        ] as $i => $action) {
            try {
                $action();
                self::fail("action $i was not refused");
            } catch (ConflictException $e) {
                self::assertStringContainsString('live mode', $e->getMessage());
            }
        }
    }

    public function testTickIsTheLiveTickInLiveModeAndUnchangedInSimulationMode(): void
    {
        self::assertSame('2027-01-05 05:00:00', $this->engine()->tick()['sim_time']);

        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00', running = 0");
        $state = $this->engine(false)->tick(); // paused simulation: the clock stays
        self::assertSame('simulation', $state['mode']);
        self::assertSame('2026-12-21 08:15:00', $state['sim_time']);
    }
}
