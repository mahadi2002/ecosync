<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Comfort\ComfortRunner;
use App\Models\User;
use App\Repositories\ActivityRepository;
use App\Repositories\ClimateRepository;
use App\Repositories\ComfortRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\SettingsRepository;
use App\Services\ActivityService;
use App\Services\DeviceToggleService;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/**
 * SCRUM-123: comfort rules on room temperature. Fans when an occupied room is too hot, the AC from 2 degrees
 * hotter, a heater when it is too cold, backing off once it is normal, empty or the reading is stale; never
 * in an empty room; a manual change wins for 60 minutes; the reason shows in the activity feed.
 */
final class ComfortRunnerTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';
    /** @var list<array<string, mixed>>|null */
    private static ?array $seedDevices = null;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['id']]);
        }
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        foreach (['device_state_log', 'occupancy_log', 'climate_readings', 'zone_comfort', 'device_schedules'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE name = 'AC-301'");
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 10:00:00', running = 0 WHERE id = 1");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    private function runner(): ComfortRunner
    {
        return SimulationEngineFactory::comfort($this->pdo());
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable(self::DAY . " $time");
    }

    private function addDevice(string $name, string $category, int $zone, string $state = 'OFF'): int
    {
        $this->pdo()->prepare('INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, ?, ?, 75, ?)')
            ->execute([$zone, $name, $category, $state]);
        return (int) $this->pdo()->lastInsertId();
    }

    private function occupied(int $zone, int $occupied, string $time): void
    {
        $this->pdo()->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SCENARIO', ?)")
            ->execute([$zone, $occupied, self::DAY . " $time"]);
    }

    private function temperature(int $zone, float $c, string $time): void
    {
        (new ClimateRepository($this->pdo()))->record($zone, 'TEMPERATURE', $c, 'SCENARIO', self::DAY . " $time");
    }

    private function state(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT state FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    /** @return array{source: string, reason: ?string} the newest log row */
    private function lastLog(): array
    {
        return $this->pdo()->query('SELECT source, reason FROM device_state_log ORDER BY id DESC LIMIT 1')->fetch();
    }

    public function testAHotOccupiedRoomTurnsTheFanOnThenTheAcAndTheFeedSaysWhy(): void
    {
        $this->addDevice('Test Fan-301', 'FAN', 1);
        $this->occupied(1, 1, '08:30:00');
        $this->temperature(1, 30.0, '09:55:00'); // the default threshold is 29 C

        $decisions = $this->runner()->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('Test Fan-301'));
        self::assertSame('OFF', $this->state('AC-301'), '30 C: fans first; the AC starts at 31 C');
        self::assertSame(['Comfort', 'Room 301 is 30.0 °C, above 29.0 °C'], [$decisions[0]['rule'], $decisions[0]['reason']]);
        $feed = (new ActivityService(new ActivityRepository($this->pdo())))->feed(null, null)['items'];
        self::assertSame(
            ['comfort', 'Comfort: Room 301 is 30.0 °C, above 29.0 °C, so Test Fan-301 was switched on'],
            [$feed[0]['kind'], $feed[0]['text']]
        );

        $this->temperature(1, 31.0, '10:05:00');
        $this->runner()->run($this->at('10:05:00'));
        self::assertSame('ON', $this->state('AC-301'), '31 C: the AC too');
        self::assertSame(['source' => 'COMFORT', 'reason' => 'Room 301 is 31.0 °C, 31.0 °C or more'], $this->lastLog());
    }

    public function testAColdOccupiedRoomGetsTheHeaterAndAnEmptyRoomNothing(): void
    {
        $this->addDevice('Test Heater-302', 'HEATER', 2);
        $this->addDevice('Test Heater-301', 'HEATER', 1);
        $this->occupied(2, 1, '09:00:00');
        $this->occupied(1, 0, '09:00:00');
        $this->temperature(2, 15.0, '09:50:00');
        $this->temperature(1, 15.0, '09:50:00');

        $this->runner()->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('Test Heater-302'), 'occupied and 15 C, below 18 C');
        self::assertSame('OFF', $this->state('Test Heater-301'), 'never in an empty room');
        self::assertSame(['source' => 'COMFORT', 'reason' => 'Room 302 is 15.0 °C, below 18.0 °C'], $this->lastLog());
    }

    public function testItBacksOffWhenNormalEmptyOrStaleAndNeverUndoesAPerson(): void
    {
        $this->addDevice('Test Fan-301', 'FAN', 1);
        $this->addDevice('Test Fan-302', 'FAN', 2);
        $this->addDevice('Test Fan-L4', 'FAN', 3, 'ON'); // switched on by a person, never by comfort
        $this->occupied(1, 1, '08:00:00');
        $this->occupied(2, 1, '08:00:00');
        $this->occupied(3, 1, '08:00:00');
        foreach ([1, 2, 3] as $zone) {
            $this->temperature($zone, 30.0, '09:55:00');
        }
        $runner = $this->runner();
        $runner->run($this->at('10:00:00'));
        self::assertSame(['ON', 'ON'], [$this->state('Test Fan-301'), $this->state('Test Fan-302')]);

        $this->temperature(1, 28.5, '10:10:00');
        $runner->run($this->at('10:10:00'));
        self::assertSame('ON', $this->state('Test Fan-301'), '28.5 C: still within 1 C of 29, so it stays on');

        $this->temperature(1, 27.5, '10:20:00');
        $this->occupied(2, 0, '10:20:00');
        $this->temperature(3, 25.0, '10:20:00');
        $runner->run($this->at('10:20:00'));
        self::assertSame('OFF', $this->state('Test Fan-301'), 'back to normal');
        self::assertSame('OFF', $this->state('Test Fan-302'), 'the room emptied');
        self::assertSame('ON', $this->state('Test Fan-L4'), 'a person switched it on: comfort never undoes that');
        $reasons = $this->pdo()->query("SELECT reason FROM device_state_log WHERE to_state = 'OFF' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertEqualsCanonicalizing(['Room 301 is back to 27.5 °C', 'Room 302 is empty'], $reasons);

        // A reading over an hour old counts as none.
        $this->temperature(1, 31.0, '10:30:00');
        $runner->run($this->at('10:30:00'));
        self::assertSame('ON', $this->state('Test Fan-301'));
        $runner->run($this->at('11:31:00'));
        self::assertSame('OFF', $this->state('Test Fan-301'));
        self::assertSame(['source' => 'COMFORT', 'reason' => 'no recent temperature reading for Room 301'], $this->lastLog());
    }

    public function testComfortStillOwnsItsAcAfterARuleChangedTheSetpointButNotAfterAPersonDid(): void
    {
        foreach (['RULE' => 'OFF', 'MANUAL' => 'ON'] as $source => $expected) {
            $this->setUp();
            $this->occupied(1, 1, '09:00:00');
            $this->temperature(1, 33.0, '10:00:00');
            $this->runner()->run($this->at('10:01:00'));
            self::assertSame('ON', $this->state('AC-301'));
            $this->pdo()->prepare("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES (?, 'ON', 'ON', ?, ?)")
                ->execute([$this->idOf('AC-301'), $source, self::DAY . ' 10:02:00']);
            $this->temperature(1, 24.0, '10:03:00');
            $this->runner()->run($this->at('10:04:00'));
            self::assertSame($expected, $this->state('AC-301'), "$source changed the setpoint, then the room cooled down");
        }
    }

    public function testAnAcComfortSwitchedOnStaysOnWhileItCoolsARunningRack(): void
    {
        $lab = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Lab 4'")->fetchColumn();
        $this->pdo()->exec("UPDATE devices SET state = IF(name = 'AC-Lab4', 'OFF', 'ON') WHERE name IN ('AC-Lab4', 'Server Rack')");
        $this->occupied($lab, 1, '09:00:00');
        $this->temperature($lab, 33.0, '10:00:00');
        $this->runner()->run($this->at('10:01:00'));
        self::assertSame('ON', $this->state('AC-Lab4'));

        $this->occupied($lab, 0, '10:02:00');
        $this->runner()->run($this->at('10:03:00'));
        self::assertSame('ON', $this->state('AC-Lab4'), 'people left, the rack still runs');

        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Server Rack'");
        $this->runner()->run($this->at('10:04:00'));
        self::assertSame('OFF', $this->state('AC-Lab4'), 'nothing left to cool');
    }

    public function testAManualOffWinsForSixtyMinutes(): void
    {
        $pdo = $this->pdo();
        $fan = $this->addDevice('Test Fan-301', 'FAN', 1, 'ON');
        $this->occupied(1, 1, '08:00:00');
        $this->temperature(1, 30.0, '09:58:00');
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        $out = (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))->toggle($admin, $fan, 'OFF');
        self::assertSame(self::DAY . ' 11:00:00', $out['override_until']);

        $runner = $this->runner();
        $this->temperature(1, 30.0, '10:30:00');
        $runner->run($this->at('10:30:00'));
        self::assertSame('OFF', $this->state('Test Fan-301'), 'switched off by hand at 10:00');
        $this->temperature(1, 30.0, '11:00:00');
        $runner->run($this->at('11:00:00'));
        self::assertSame('ON', $this->state('Test Fan-301'), 'the 60 minutes are over');
    }

    public function testAZoneCanHaveItsOwnThresholdsOrNoComfortAndASchedulesWindowWins(): void
    {
        $this->addDevice('Test Fan-301', 'FAN', 1);
        $this->addDevice('Test Fan-302', 'FAN', 2);
        $this->addDevice('Test Fan-L4', 'FAN', 3);
        $this->addDevice('Test Fan-FO', 'FAN', 4, 'ON');
        foreach ([1, 2, 3, 4] as $zone) {
            $this->occupied($zone, 1, '08:00:00');
            $this->temperature($zone, 27.0, '09:55:00');
        }
        $comfort = new ComfortRepository($this->pdo());
        $comfort->saveThresholds(1, 26.0, 18.0, true);
        $comfort->saveThresholds(2, 26.0, 18.0, false);
        $comfort->saveThresholds(3, 26.0, 18.0, true);
        $comfort->saveThresholds(4, 26.0, 18.0, true);
        $schedules = new ScheduleRepository($this->pdo());
        // Lab 4's fan: an evening schedule. Outside its window the schedule lets go, so comfort may run it.
        $schedules->save($this->idOf('Test Fan-L4'), ['MON'], '18:00', '23:00', true, 1);
        // The Faculty Office fan: a schedule keeps it on from 09:00 to 12:00, so comfort leaves it to the schedule.
        $schedules->save($this->idOf('Test Fan-FO'), ['MON'], '09:00', '12:00', true, 1);
        $runner = SimulationEngineFactory::schedules($this->pdo());
        $comfortRunner = SimulationEngineFactory::comfort($this->pdo(), static fn (string $now): array => $runner->keptOnAt($now));

        $comfortRunner->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('Test Fan-301'), 'its own threshold, 26 C');
        self::assertSame('OFF', $this->state('Test Fan-302'), 'comfort is off for Room 302');
        self::assertSame('ON', $this->state('Test Fan-L4'), 'outside its schedule\'s window: comfort runs it');
        self::assertSame(
            [$this->idOf('Test Fan-301'), $this->idOf('Test Fan-L4')],
            $comfortRunner->keptOnAt(self::DAY . ' 10:00:00'),
            'the Faculty Office fan is the schedule\'s, not comfort\'s'
        );
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM device_state_log WHERE device_id = {$this->idOf('Test Fan-FO')}")->fetchColumn());
    }

    public function testTheTickRunsComfortThroughTheEngineFromScenarioStyleReadings(): void
    {
        $pdo = $this->pdo();
        $this->addDevice('Test Fan-301', 'FAN', 1);
        $this->occupied(1, 1, '08:00:00');
        $this->temperature(1, 30.0, '10:10:00');
        $state = SimulationEngineFactory::create($pdo, false)->step(15); // 10:00 to 10:15

        self::assertSame('ON', $this->state('Test Fan-301'));
        self::assertContains('Comfort', array_column($state['rule_decisions'], 'rule'));
    }

    private function idOf(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }
}
