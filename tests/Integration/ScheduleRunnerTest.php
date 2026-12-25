<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Models\User;
use App\Repositories\DeviceStateRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\SettingsRepository;
use App\Schedules\ScheduleRunner;
use App\Schedules\ScheduleWindow;
use App\Services\ActivityService;
use App\Repositories\ActivityRepository;
use App\Services\DeviceStateMachine;
use App\Services\DeviceToggleService;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/**
 * SCRUM-121: schedules switch devices on every tick through the logged state change, a manual
 * change wins for 60 minutes, a safety-critical device is never switched off, no rule switches a
 * device off while its schedule keeps it on, and outside its window the device belongs to the
 * rules and to people again.
 */
final class ScheduleRunnerTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21'; // a Monday, the scenario day
    private const WEEK = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
    /** @var list<array<string, mixed>>|null */
    private static ?array $seedDevices = null;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM device_schedules');
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['id']]);
        }
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('DELETE FROM occupancy_log');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00', running = 0 WHERE id = 1");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec('DELETE FROM device_schedules');
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    /** Dusk 17:20 and dawn 06:30, as in the ticket's example. */
    private function runner(): ScheduleRunner
    {
        $pdo = $this->pdo();
        return new ScheduleRunner(
            new ScheduleRepository($pdo),
            new DeviceStateRepository($pdo),
            new ScheduleWindow(static fn (string $event, string $date): int => $event === 'DUSK' ? 17 * 60 + 20 : 6 * 60 + 30),
            new DeviceStateMachine(static function (string $line): void {
            }), // the refusal is expected in one test; keep the output clean
        );
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable(self::DAY . " $time");
    }

    private function addDevice(string $name, string $category, int $zone, string $state, bool $safety = false): int
    {
        $this->pdo()->prepare(
            'INSERT INTO devices (zone_id, name, category, rated_watt, safety_critical, state) VALUES (?, ?, ?, 60, ?, ?)'
        )->execute([$zone, $name, $category, (int) $safety, $state]);
        return (int) $this->pdo()->lastInsertId();
    }

    /** @param list<string> $days */
    private function schedule(int $deviceId, string $on, string $off, array $days = self::WEEK): void
    {
        (new ScheduleRepository($this->pdo()))->save($deviceId, $days, $on, $off, true, 1);
    }

    private function state(int $id): string
    {
        $stmt = $this->pdo()->prepare('SELECT state FROM devices WHERE id = ?');
        $stmt->execute([$id]);
        return (string) $stmt->fetchColumn();
    }

    public function testAnEveningScheduleSwitchesTheLampOnAndOffAndTheFeedShowsBoth(): void
    {
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'OFF');
        $this->schedule($lamp, '18:00', '23:00');
        $runner = $this->runner();

        self::assertSame([], $runner->run($this->at('17:59:00')), 'before the on time: already off, nothing to do');
        $on = $runner->run($this->at('18:00:00'));
        self::assertSame('ON', $this->state($lamp));
        self::assertSame(['Test Lamp', 'OFF', 'ON', 'APPLIED', 'Schedule'], [$on[0]['device'], $on[0]['from'], $on[0]['to'], $on[0]['outcome'], $on[0]['rule']]);
        self::assertSame([], $runner->run($this->at('22:00:00')), 'inside the window: nothing to do');
        $runner->run($this->at('23:00:00'));
        self::assertSame('OFF', $this->state($lamp));

        $log = $this->pdo()->query('SELECT source, from_state, to_state, sim_time, rule_id FROM device_state_log ORDER BY id')->fetchAll();
        self::assertSame([
            ['source' => 'SCHEDULE', 'from_state' => 'OFF', 'to_state' => 'ON', 'sim_time' => self::DAY . ' 18:00:00', 'rule_id' => null],
            ['source' => 'SCHEDULE', 'from_state' => 'ON', 'to_state' => 'OFF', 'sim_time' => self::DAY . ' 23:00:00', 'rule_id' => null],
        ], $log);

        $feed = (new ActivityService(new ActivityRepository($this->pdo())))->feed(null, null)['items'];
        self::assertSame('Schedule changed Test Lamp: ON to OFF', $feed[0]['text']);
        self::assertSame('Schedule changed Test Lamp: OFF to ON', $feed[1]['text']);
        self::assertSame(['schedule', 'SCHEDULE'], [$feed[0]['kind'], $feed[0]['source']]);
    }

    /** 15:00 to 17:00 and again 18:00 to 21:00, and only 10:00 to 12:00 on another day. */
    public function testSeveralTimesADaySwitchTheLampOnAndOffEachTime(): void
    {
        $lamp = $this->addDevice('Test many times', 'LIGHTING', 1, 'OFF');
        (new ScheduleRepository($this->pdo()))->save($lamp, ['MON'], '15:00', '17:00', true, 1, [['18:00', '21:00', ['MON']], ['10:00', '12:00', ['FRI']]]);
        $state = fn (): string => (string) $this->pdo()->query("SELECT state FROM devices WHERE id = $lamp")->fetchColumn();
        foreach (['11:00' => 'OFF', '15:00' => 'ON', '16:59' => 'ON', '17:00' => 'OFF', '17:30' => 'OFF', '18:00' => 'ON', '20:59' => 'ON', '21:00' => 'OFF', '22:00' => 'OFF'] as $time => $want) {
            $this->runner()->run($this->at("$time:00"));
            self::assertSame($want, $state(), $time);
        }
        self::assertSame([$lamp], $this->runner()->keptOnAt(self::DAY . ' 19:00:00'), 'no rule switches it off in the second time');
        self::assertSame([$lamp], $this->runner()->wantedOnAt('2026-12-25 11:00:00'), 'Friday has its own time');
        self::assertSame([], $this->runner()->wantedOnAt('2026-12-25 16:00:00'), 'and not the ones of Monday');
    }

    public function testDuskToDawnTurnsTheLightOnAtSunset(): void
    {
        $light = $this->addDevice('Test Porch light', 'LIGHTING', 1, 'OFF');
        $this->schedule($light, 'DUSK', 'DAWN');
        $runner = $this->runner();

        $runner->run($this->at('17:19:00'));
        self::assertSame('OFF', $this->state($light));
        $runner->run($this->at('17:20:00'));
        self::assertSame('ON', $this->state($light), 'sunset is 17:20');
        $runner->run(new DateTimeImmutable('2026-12-22 06:30:00'));
        self::assertSame('OFF', $this->state($light), 'dawn');
    }

    public function testAManualOffWinsForSixtyMinutesThenTheScheduleTakesOver(): void
    {
        $pdo = $this->pdo();
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'ON');
        $this->schedule($lamp, '18:00', '23:00');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 19:00:00' WHERE id = 1");
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        $out = (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))->toggle($admin, $lamp, 'OFF');
        self::assertSame(self::DAY . ' 20:00:00', $out['override_until']);

        $runner = $this->runner();
        $runner->run($this->at('19:30:00'));
        self::assertSame('OFF', $this->state($lamp), 'the manual off still wins');
        $runner->run($this->at('19:59:00'));
        self::assertSame('OFF', $this->state($lamp));
        $runner->run($this->at('20:00:00'));
        self::assertSame('ON', $this->state($lamp), 'override over at 20:00: the schedule says on');
    }

    public function testASafetyCriticalDeviceIsSwitchedOnButNeverOff(): void
    {
        $pump = $this->addDevice('Test Pump', 'WATER_PUMP', 1, 'OFF', true);
        $this->schedule($pump, '18:00', '23:00'); // the service refuses this; the runner must hold even so
        $runner = $this->runner();

        $runner->run($this->at('18:00:00'));
        self::assertSame('ON', $this->state($pump));
        self::assertSame([], $runner->run($this->at('23:30:00')), 'off time: refused, nothing applied');
        self::assertSame('ON', $this->state($pump));
    }

    public function testAPausedEvChargerAndADisabledScheduleAreLeftAlone(): void
    {
        $pdo = $this->pdo();
        $ev = $this->addDevice('Test EV', 'EV_CHARGER', 5, 'PAUSED');
        $this->schedule($ev, '18:00', '23:00');
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'OFF');
        $this->schedule($lamp, '18:00', '23:00');
        $pdo->exec("UPDATE device_schedules SET enabled = 0 WHERE device_id = $lamp");

        self::assertSame([], $this->runner()->run($this->at('19:00:00')));
        self::assertSame('PAUSED', $this->state($ev));
        self::assertSame('OFF', $this->state($lamp));
        self::assertSame([$ev], $this->runner()->keptOnAt(self::DAY . ' 19:00:00'), 'the disabled one keeps nothing on');
        self::assertSame([], $this->runner()->keptOnAt(self::DAY . ' 12:00:00'), 'outside its window a schedule keeps nothing on');
    }

    private function idOf(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<string> "HH:MM SOURCE FROM->TO" for one device, in order */
    private function changes(int $deviceId): array
    {
        $stmt = $this->pdo()->prepare('SELECT sim_time, source, from_state, to_state FROM device_state_log WHERE device_id = ? ORDER BY sim_time, id');
        $stmt->execute([$deviceId]);
        return array_map(static fn (array $r): string => substr($r['sim_time'], 11, 5) . " {$r['source']} {$r['from_state']}->{$r['to_state']}", $stmt->fetchAll());
    }

    /** Steps the engine in 15-minute ticks, as the dashboard does, from $from to $to on the scenario day. */
    private function play(string $from, string $to): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " $from:00', running = 0 WHERE id = 1");
        $engine = SimulationEngineFactory::create($pdo, false);
        $minutes = (strtotime(self::DAY . " $to") - strtotime(self::DAY . " $from")) / 60;
        for ($i = 0; $i < $minutes / 15; $i++) {
            $engine->step(15);
        }
    }

    public function testOutsideItsWindowADuskToDawnLightIsFreeForTheRules(): void
    {
        // Lights-301 has a dusk-to-dawn schedule (Dhaka: dawn 06:34). The schedule switches it off at
        // dawn; in the day the rules decide again, so when the scenario fills Room 301 at 08:30,
        // "Lights on when a zone fills" switches it back on.
        $light = $this->idOf('Lights-301');
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE id = $light");
        $this->schedule($light, 'DUSK', 'DAWN');

        $this->play('06:15', '08:45');

        self::assertSame('ON', $this->state($light));
        self::assertSame(['06:45 SCHEDULE ON->OFF', '08:30 RULE OFF->ON'], $this->changes($light));
    }

    public function testAScheduledEvChargerIsStillPausedAtHighCarbonAndSwitchedOffAtTheEnd(): void
    {
        // EV-Charger-1 is scheduled 16:00 to 21:00. Inside the window the carbon rules still act: the
        // scenario's grid carbon is high from 17:00 to 20:00, so it is paused then and resumed after.
        $ev = $this->idOf('EV-Charger-1');
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE id = $ev");
        // No peak limit here: this test is about the schedule and the carbon rules (CR-003's limit is SolarGridTest's).
        $this->pdo()->exec('UPDATE sites SET peak_grid_limit_kw = NULL WHERE id = 1');
        $this->schedule($ev, '16:00', '21:00');

        $this->play('15:45', '21:15');

        self::assertSame('OFF', $this->state($ev));
        self::assertSame([
            '16:00 SCHEDULE OFF->ON',
            '17:00 RULE ON->PAUSED',
            '20:00 RULE PAUSED->ON',
            '21:00 SCHEDULE ON->OFF',
        ], $this->changes($ev));
    }

    public function testALightSwitchedOnByHandOutsideItsWindowStaysOn(): void
    {
        $pdo = $this->pdo();
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'OFF');
        $this->schedule($lamp, '18:00', '23:00');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 12:00:00' WHERE id = 1");
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))->toggle($admin, $lamp, 'ON');

        self::assertSame([], $this->runner()->run($this->at('14:00:00')), 'after the override too: outside the window it is free');
        self::assertSame('ON', $this->state($lamp));
    }

    public function testTheSwitchOffActsOnceAndNeverForAWindowThatEndedBeforeTheScheduleWasSaved(): void
    {
        $pdo = $this->pdo();
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'ON');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 12:00:00' WHERE id = 1");
        $this->schedule($lamp, '06:00', '08:00'); // today's window ended at 08:00, before the schedule existed
        $runner = $this->runner();

        self::assertSame([], $runner->run($this->at('12:30:00')), 'saving a schedule does not switch the lamp off');
        self::assertSame('ON', $this->state($lamp));

        // Tomorrow's window: the lamp is still on at 08:00, so the schedule switches it off, once.
        $off = $runner->run(new DateTimeImmutable('2026-12-22 08:00:00'));
        self::assertSame([['OFF', 'Test Lamp']], array_map(static fn (array $d): array => [$d['to'], $d['device']], $off));
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE id = $lamp"); // on again without a logged change
        self::assertSame([], $runner->run(new DateTimeImmutable('2026-12-22 09:00:00')), 'that window was already handled');
        self::assertSame('ON', $this->state($lamp));
    }

    public function testTheTickRunsSchedulesAndTheRulesLeaveAScheduledLightAlone(): void
    {
        $pdo = $this->pdo();
        // Room 301 empty since 16:00: "Lights off in empty zones" wants every light there off.
        $pdo->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (1, 0, 'SCENARIO', ?)")
            ->execute([self::DAY . ' 16:00:00']);
        $lamp = $this->addDevice('Test Lamp', 'LIGHTING', 1, 'OFF');
        $this->schedule($lamp, '17:00', '23:00');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 16:45:00', running = 0 WHERE id = 1");

        $state = SimulationEngineFactory::create($pdo, false)->step(30); // to 17:15

        self::assertSame('ON', $this->state($lamp), 'the schedule switched it on and no rule switched it back');
        self::assertSame('OFF', $this->state((int) $pdo->query("SELECT id FROM devices WHERE name = 'Lights-301'")->fetchColumn()),
            'an unscheduled light in the same empty room is switched off by the rule');
        $sources = $pdo->query("SELECT source FROM device_state_log WHERE device_id = $lamp")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['SCHEDULE'], $sources);
        $byRule = array_column($state['rule_decisions'], 'rule', 'device');
        self::assertSame('Schedule', $byRule['Test Lamp']);
    }
}
