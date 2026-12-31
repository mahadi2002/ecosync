<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\SavingsRepository;
use App\Models\User;
use App\Repositories\SettingsRepository;
use App\Services\DeviceToggleService;
use App\Repositories\SimulationRepository;
use App\Services\SavingsCalculator;
use App\Simulation\RuleEngine;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/** SCRUM-26 (FR-10, NFR-03): the four rules, the conflict order, overrides and logging. */
final class RuleEngineTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';
    /** @var list<array<string, mixed>>|null */
    private static ?array $seedDevices = null;
    /** @var list<array{int, string, DateTimeImmutable}> */
    private array $blocked = [];

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until, setpoint_c FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ?, setpoint_c = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['setpoint_c'], $row['id']]);
        }
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('DELETE FROM occupancy_log');
        $pdo->exec('DELETE FROM external_cache');
        $pdo->exec('UPDATE rules SET enabled = 1');
        $pdo->exec('DELETE FROM savings_runs');
        $this->blocked = [];
    }

    private function engine(): RuleEngine
    {
        $pdo = $this->pdo();
        return new RuleEngine(
            new RuleEngineRepository($pdo),
            new DeviceStateRepository($pdo),
            new DashboardRepository($pdo),
            function (int $deviceId, string $rule, DateTimeImmutable $at): void {
                $this->blocked[] = [$deviceId, $rule, $at];
            },
        );
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable(self::DAY . " $time");
    }

    private function id(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function state(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT state FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    private function addDevice(string $name, string $category, int $zone, string $state, bool $safety = false): int
    {
        $this->pdo()->prepare(
            'INSERT INTO devices (zone_id, name, category, rated_watt, safety_critical, state) VALUES (?, ?, ?, 1000, ?, ?)'
        )->execute([$zone, $name, $category, (int) $safety, $state]);
        return $this->id($name);
    }

    private function carbon(int $grams): void
    {
        $this->pdo()->prepare("REPLACE INTO external_cache (source, payload, fetched_at, ok) VALUES ('CARBON', ?, NOW(), 1)")
            ->execute([json_encode(['carbonIntensity' => $grams])]);
    }

    private function solar(float $wattsPerM2): void
    {
        $this->pdo()->prepare("REPLACE INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', ?, NOW(), 1)")
            ->execute([json_encode(['current' => ['shortwave_radiation' => $wattsPerM2]])]);
    }

    private function occupancy(int $zone, int $occupied, string $time): void
    {
        $this->pdo()->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SCENARIO', ?)")
            ->execute([$zone, $occupied, self::DAY . " $time"]);
    }

    private function ruleId(string $actionKey): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM rules WHERE action_key = ?');
        $stmt->execute([$actionKey]);
        return (int) $stmt->fetchColumn();
    }

    /** @return list<array<string, mixed>> */
    private function log(): array
    {
        return $this->pdo()->query('SELECT * FROM device_state_log ORDER BY id')->fetchAll();
    }

    public function testHighCarbonPausesAnEvChargerAndLogsTheRule(): void
    {
        $ev = $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at('10:00:00'));

        self::assertSame('PAUSED', $this->state('Test EV'));
        self::assertSame('APPLIED', $decisions[0]['outcome']);
        $log = $this->log();
        self::assertCount(4, $log);
        $evLogs = array_values(array_filter($log, static fn (array $row): bool => (int) $row['device_id'] === $ev));
        self::assertCount(1, $evLogs);
        self::assertSame('RULE', $evLogs[0]['source']);
        self::assertSame($this->ruleId('PAUSE_EV_CHARGERS'), (int) $evLogs[0]['rule_id']);
        self::assertSame(self::DAY . ' 10:00:00', $evLogs[0]['sim_time']);
    }

    public function testMediumOrUnknownCarbonPausesNothing(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->engine()->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('Test EV'), 'no carbon data');
        $this->carbon(500);
        $this->engine()->run($this->at('10:15:00'));
        self::assertSame('ON', $this->state('Test EV'));
        self::assertSame([], $this->log());
    }

    public function testAcSetpointRuleRaisesTheOnAcsTo26AndLogsItOnce(): void
    {
        $this->pdo()->exec("UPDATE rules SET enabled = 0 WHERE action_key <> 'RAISE_AC_SETPOINT_2C'");
        $this->carbon(700);
        $engine = $this->engine();

        $first = $engine->run($this->at('10:00:00'));

        // the seed has two ACs ON (AC-301, AC-Lab4) and two OFF (AC-302, AC-Faculty)
        self::assertSame([$this->id('AC-301'), $this->id('AC-Lab4')], array_column($first, 'device_id'));
        self::assertSame(['APPLIED', 'APPLIED'], array_column($first, 'outcome'));
        self::assertSame('ON', $this->state('AC-301'), 'the AC stays on');
        $setpoints = $this->pdo()->query("SELECT name, setpoint_c FROM devices WHERE category = 'HVAC' ORDER BY id")
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['AC-301' => '26.0', 'AC-302' => '24.0', 'AC-Lab4' => '26.0', 'AC-Faculty' => '24.0'], $setpoints);
        $log = $this->log();
        self::assertCount(2, $log);
        self::assertSame(['ON', 'ON', 'RULE'], [$log[0]['from_state'], $log[0]['to_state'], $log[0]['source']]);
        self::assertSame($this->ruleId('RAISE_AC_SETPOINT_2C'), (int) $log[0]['rule_id']);

        self::assertSame([], $engine->run($this->at('10:15:00')), 'already at 26: nothing more');
        self::assertCount(2, $this->log());
    }

    /** CR-002 (the owner's decision): the rules are the UIU building's and never switch a device in another User's Space. */
    public function testARuleNeverSwitchesADeviceInAnotherUsersSpace(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM zones WHERE name = 'Test Home room'");
        $pdo->exec("DELETE FROM sites WHERE name = 'Test home'");
        $pdo->exec("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Home Owner', 'home-owner@rules.test', 'x', 'USER', 'ACTIVE')
                    ON DUPLICATE KEY UPDATE status = 'ACTIVE'");
        $owner = (int) $pdo->query("SELECT id FROM users WHERE email = 'home-owner@rules.test'")->fetchColumn();
        $pdo->exec("INSERT INTO sites (name, type, created_by) VALUES ('Test home', 'HOME', $owner)");
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Test Home room', '1', 'HOME_ROOM', MD5(RAND()))");
        $room = (int) $pdo->lastInsertId();
        $this->addDevice('Test Home EV', 'EV_CHARGER', $room, 'ON');
        $this->addDevice('Test Home light', 'LIGHTING', $room, 'ON');
        $this->addDevice('Test Campus EV', 'EV_CHARGER', 1, 'ON');
        $this->occupancy($room, 0, '08:00:00');
        $this->occupancy(1, 0, '08:00:00');
        $this->carbon(700);

        $this->engine()->run($this->at('10:00:00'));

        self::assertSame('PAUSED', $this->state('Test Campus EV'), 'the UIU EV charger pauses at high carbon');
        self::assertSame('OFF', $this->state('Lights-301'), 'and the empty UIU room\'s lights go off');
        self::assertSame('ON', $this->state('Test Home EV'), "the rules never touch another User's Space");
        self::assertSame('ON', $this->state('Test Home light'));
        $homeLogs = $pdo->query("SELECT COUNT(*) FROM device_state_log l JOIN devices d ON d.id = l.device_id WHERE d.zone_id = $room")->fetchColumn();
        self::assertSame(0, (int) $homeLogs);
        $pdo->exec("DELETE FROM devices WHERE zone_id = $room");
        $pdo->exec("DELETE FROM occupancy_log WHERE zone_id = $room");
        $pdo->exec("DELETE FROM zones WHERE id = $room");
        $pdo->exec("DELETE FROM sites WHERE id = $site");
    }

    public function testLightsGoOffOnlyAfterTheZoneWasEmptyForThirtyMinutes(): void
    {
        $this->occupancy(1, 1, '08:30:00');
        $this->occupancy(1, 0, '10:00:00');
        $engine = $this->engine();

        $engine->run($this->at('10:29:59'));
        self::assertSame('ON', $this->state('Lights-301'), 'grace period not over');

        $decisions = $engine->run($this->at('10:30:00'));
        self::assertSame('OFF', $this->state('Lights-301'));
        self::assertSame('APPLIED', $decisions[0]['outcome']);
        $log = $this->log();
        self::assertSame($this->ruleId('LIGHTS_OFF'), (int) $log[0]['rule_id']);
        self::assertSame('RULE', $log[0]['source']);
        self::assertSame('ON', $this->state('Lights-Lab4'), 'no occupancy data for that zone');
    }

    public function testAnOccupiedZoneKeepsItsLightsAndAReturnRestartsTheGrace(): void
    {
        $this->occupancy(1, 0, '10:00:00');
        $this->occupancy(1, 1, '10:20:00');
        $this->occupancy(1, 0, '10:25:00');
        $this->engine()->run($this->at('10:40:00')); // empty only since 10:25
        self::assertSame('ON', $this->state('Lights-301'));
        $this->occupancy(1, 1, '10:45:00');
        $this->engine()->run($this->at('11:30:00'));
        self::assertSame('ON', $this->state('Lights-301'));
        $this->engine()->run($this->at('10:41:00'));
        self::assertSame('ON', $this->state('Lights-301'));
    }

    public function testHighSolarStartsAPausedLoad(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'PAUSED');
        $this->solar(600);
        $this->engine()->run($this->at('12:00:00'));
        self::assertSame('ON', $this->state('Test EV'));
        self::assertSame($this->ruleId('START_DEFERRED_LOADS'), (int) $this->log()[0]['rule_id']);

        $this->addDevice('Test EV 2', 'EV_CHARGER', 1, 'PAUSED');
        $this->solar(300);
        $this->engine()->run($this->at('12:15:00'));
        self::assertSame('PAUSED', $this->state('Test EV 2'), 'solar not high');
    }

    public function testASafetyCriticalDeviceIsNeverSwitchedOffAndTheHookFires(): void
    {
        $light = $this->addDevice('Test Safety Light', 'LIGHTING', 1, 'ON', true);
        $ev = $this->addDevice('Test Safety EV', 'EV_CHARGER', 1, 'ON', true);
        $this->occupancy(1, 0, '09:00:00');
        $this->carbon(700);

        $decisions = $this->engine()->run($this->at('10:00:00'));

        self::assertSame('ON', $this->state('Test Safety Light'));
        self::assertSame('ON', $this->state('Test Safety EV'));
        self::assertSame('OFF', $this->state('Lights-301'), 'normal lights in the same zone still go off');
        $ids = array_column($this->blocked, 0);
        sort($ids);
        self::assertSame([$light, $ev], $ids);
        self::assertSame('Lights off in empty zones', $this->blocked[array_search($light, array_column($this->blocked, 0), true)][1]);
        self::assertSame('2026-12-21 10:00:00', $this->blocked[0][2]->format('Y-m-d H:i:s'));
        self::assertCount(2, array_filter($decisions, static fn (array $d): bool => $d['outcome'] === 'BLOCKED_SAFETY'));
        foreach ($this->log() as $row) {
            self::assertNotContains((int) $row['device_id'], [$light, $ev]);
        }
    }

    public function testASafetyCriticalDeviceMayStillBeStarted(): void
    {
        $this->addDevice('Test Safety EV', 'EV_CHARGER', 1, 'PAUSED', true);
        $this->solar(800);
        $this->engine()->run($this->at('12:00:00'));
        self::assertSame('ON', $this->state('Test Safety EV'));
        self::assertSame([], $this->blocked);
    }

    public function testAManualOverrideBeatsTheRulesUntilItEnds(): void
    {
        $this->occupancy(1, 0, '09:00:00');
        $this->pdo()->exec("UPDATE devices SET override_until = '" . self::DAY . " 11:00:00' WHERE name = 'Lights-301'");

        $this->engine()->run($this->at('10:30:00'));
        self::assertSame('ON', $this->state('Lights-301'));
        self::assertNotContains($this->id('Lights-301'), array_map(static fn (array $row): int => (int) $row['device_id'], $this->log()));

        $this->engine()->run($this->at('11:00:01'));
        self::assertSame('OFF', $this->state('Lights-301'));
    }

    public function testAManualToggleHoldsOffTheRulesForTheOverrideInSimulatedTime(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 10:00:00' WHERE id = 1");
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Lights-301'");
        $this->occupancy(1, 0, '08:00:00');
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        $toggle = new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo));

        $out = $toggle->toggle($admin, $this->id('Lights-301'), 'ON'); // override_minutes = 60
        self::assertSame(self::DAY . ' 11:00:00', $out['override_until']);

        $this->engine()->run($this->at('10:30:00'));
        self::assertSame('ON', $this->state('Lights-301'), 'still inside the 60 minutes');
        $this->engine()->run($this->at('11:05:00'));
        self::assertSame('OFF', $this->state('Lights-301'), 'override over');

        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    public function testRule5SwitchesBackOnTheLightsRule3SwitchedOffWhenTheRoomFills(): void
    {
        $this->occupancy(1, 0, '10:00:00');
        $engine = $this->engine();
        $engine->run($this->at('10:30:00'));
        self::assertSame('OFF', $this->state('Lights-301'), 'rule 3 after 30 empty minutes');

        $this->occupancy(1, 1, '11:00:00');
        $decisions = $engine->run($this->at('11:00:00'));

        self::assertSame('ON', $this->state('Lights-301'));
        $lights = array_values(array_filter($decisions, fn (array $d): bool => $d['device_id'] === $this->id('Lights-301')));
        self::assertCount(1, $lights, 'rule 3 does not also act on the now occupied zone in the same tick');
        self::assertSame(['Lights on when a zone fills', 'OFF', 'ON', 'APPLIED'], [$lights[0]['rule'], $lights[0]['from'], $lights[0]['to'], $lights[0]['outcome']]);
        $rows = array_filter($this->log(), fn (array $row): bool => (int) $row['device_id'] === $this->id('Lights-301'));
        $last = end($rows);
        self::assertSame(['RULE', $this->ruleId('LIGHTS_ON_OCCUPIED'), self::DAY . ' 11:00:00'], [$last['source'], (int) $last['rule_id'], $last['sim_time']]);

        self::assertSame([], $engine->run($this->at('11:15:00')), 'rules 3 and 5 do not fight while the room is in use');
        self::assertSame('ON', $this->state('Lights-301'));
    }

    public function testRule5NeverUndoesAPersonsOffAndLeavesLightsNoRuleTouched(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 09:00:00' WHERE id = 1");
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))
            ->toggle($admin, $this->id('Lights-301'), 'OFF'); // a person switches it off; override until 10:00

        $this->occupancy(1, 1, '11:00:00'); // Room 301 fills after the override is over
        $this->occupancy(2, 1, '11:00:00'); // Room 302: Lights-302 is OFF in the seed and was never switched
        $decisions = $this->engine()->run($this->at('11:00:00'));

        self::assertSame('OFF', $this->state('Lights-301'), 'a manual OFF stays off');
        self::assertSame('OFF', $this->state('Lights-302'), 'only lights a rule switched off come back');
        self::assertSame([], array_values(array_filter($decisions, static fn (array $d): bool => str_starts_with((string) $d['device'], 'Lights'))));
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    public function testAManualSwitchIsLoggedAtTheSimulatedTime(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 08:30:00' WHERE id = 1");
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');

        (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))
            ->toggle($admin, $this->id('AC-302'), 'ON');

        $last = $this->log()[count($this->log()) - 1];
        self::assertSame(['MANUAL', self::DAY . ' 08:30:00'], [$last['source'], $last['sim_time']]);
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    private function outsideTemperature(float $celsius): void
    {
        $this->pdo()->prepare("REPLACE INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', ?, NOW(), 1)")
            ->execute([json_encode(['current' => ['temperature_2m' => $celsius, 'shortwave_radiation' => 0]])]);
    }

    private function setpoint(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT setpoint_c FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    public function testRule7PutsARuleRaisedSetpointBackWhenCarbonDrops(): void
    {
        $this->carbon(700);
        $this->engine()->run($this->at('17:00:00'));
        self::assertSame('26.0', $this->setpoint('AC-301'));

        $this->carbon(550);
        $decisions = $this->engine()->run($this->at('20:00:00'));

        self::assertSame('24.0', $this->setpoint('AC-301'));
        $ac = array_values(array_filter($decisions, fn (array $d): bool => $d['device_id'] === $this->id('AC-301')));
        self::assertSame(['Restore AC setpoint when carbon is normal', 26.0, 24.0], [$ac[0]['rule'], $ac[0]['setpoint_from'], $ac[0]['setpoint_to']]);
        $last = array_values(array_filter($this->log(), fn (array $r): bool => (int) $r['device_id'] === $this->id('AC-301')));
        $last = $last[count($last) - 1];
        self::assertSame(['ON', 'ON', 'RULE', $this->ruleId('RESTORE_AC_SETPOINT')], [$last['from_state'], $last['to_state'], $last['source'], (int) $last['rule_id']]);
        self::assertSame([], array_filter($this->engine()->run($this->at('20:15:00')), static fn (array $d): bool => isset($d['setpoint_to'])), 'nothing more to restore');
    }

    public function testRule7LeavesASetpointAPersonSet(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET setpoint_c = 26.0 WHERE name = 'AC-301'");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, sim_time)
                    SELECT id, 'ON', 'ON', 'MANUAL', 1, '" . self::DAY . " 16:00:00' FROM devices WHERE name = 'AC-301'");
        $this->carbon(550);

        $this->engine()->run($this->at('20:00:00'));

        self::assertSame('26.0', $this->setpoint('AC-301'));
    }

    public function testRule6RestartsAChargerARulePausedOnceCarbonDrops(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(700);
        $this->engine()->run($this->at('17:00:00'));
        self::assertSame('PAUSED', $this->state('Test EV'));

        $this->engine()->run($this->at('18:00:00'));
        self::assertSame('PAUSED', $this->state('Test EV'), 'carbon still high');

        $this->carbon(550);
        $decisions = $this->engine()->run($this->at('20:00:00'));
        self::assertSame('ON', $this->state('Test EV'));
        $ev = array_values(array_filter($decisions, fn (array $d): bool => $d['device_id'] === $this->id('Test EV')));
        self::assertSame(['Resume EV chargers when carbon is normal', 'PAUSED', 'ON'], [$ev[0]['rule'], $ev[0]['from'], $ev[0]['to']]);
    }

    public function testComfortRulesWaitWhenCarbonIsUnknown(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(700);
        $this->engine()->run($this->at('17:00:00'));
        $this->pdo()->exec("DELETE FROM external_cache WHERE source = 'CARBON'");

        $this->engine()->run($this->at('20:00:00'));

        self::assertSame('PAUSED', $this->state('Test EV'), 'no carbon data is not "carbon is normal"');
        self::assertSame('26.0', $this->setpoint('AC-301'));
    }

    public function testRule8SwitchesOnTheAcsOfAnOccupiedHotRoom(): void
    {
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'AC-301'");
        $this->occupancy(1, 1, '13:00:00');
        $this->outsideTemperature(27.9);
        $this->engine()->run($this->at('13:00:00'));
        self::assertSame('OFF', $this->state('AC-301'), 'below 28 C');

        $this->outsideTemperature(30);
        $decisions = $this->engine()->run($this->at('13:15:00'));

        self::assertSame('ON', $this->state('AC-301'));
        $ac = array_values(array_filter($decisions, fn (array $d): bool => $d['device_id'] === $this->id('AC-301')));
        self::assertSame('AC on when an occupied room is hot', $ac[0]['rule']);
        self::assertSame('OFF', $this->state('AC-302'), 'Room 302 is not occupied');
    }

    public function testRule8WaitsWhileAPersonsOffStillHolds(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 13:00:00' WHERE id = 1");
        $admin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-01-01 00:00:00');
        (new DeviceToggleService(new DeviceStateRepository($pdo), new SettingsRepository($pdo)))
            ->toggle($admin, $this->id('AC-301'), 'OFF'); // override until 14:00
        $this->occupancy(1, 1, '13:00:00');
        $this->outsideTemperature(30);

        $this->engine()->run($this->at('13:10:00'));
        self::assertSame('OFF', $this->state('AC-301'), 'a person switched it off 10 minutes ago');
        $this->engine()->run($this->at('14:05:00'));
        self::assertSame('ON', $this->state('AC-301'), 'the override is over');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00' WHERE id = 1");
    }

    public function testInAHighCarbonHourTheSavingRulesStillWin(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->occupancy(1, 1, '17:00:00');
        $this->outsideTemperature(30);
        $this->carbon(700);
        $engine = $this->engine();

        $engine->run($this->at('17:00:00'));
        $engine->run($this->at('17:15:00'));

        self::assertSame('PAUSED', $this->state('Test EV'));
        self::assertSame('26.0', $this->setpoint('AC-301'), 'rule 2 holds; rule 7 waits for normal carbon');
        $comfort = array_filter($this->log(), fn (array $r): bool => in_array((int) $r['rule_id'], [$this->ruleId('RESUME_EV_CHARGERS'), $this->ruleId('RESTORE_AC_SETPOINT')], true));
        self::assertSame([], $comfort);
    }

    public function testComfortRulesLeaveSafetyCriticalSetpointsAlone(): void
    {
        $id = $this->addDevice('Test Safety AC', 'HVAC', 1, 'ON', true);
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET setpoint_c = 26.0 WHERE id = $id");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES ($id, 'ON', 'ON', 'RULE', '" . self::DAY . " 17:00:00')");
        $this->carbon(550);

        $this->engine()->run($this->at('20:00:00'));

        self::assertSame('26.0', $this->setpoint('Test Safety AC'));
    }

    public function testTheLowerPriorityNumberWinsWhenTwoRulesWantTheSameDevice(): void
    {
        // Carbon high pauses (priority 1), solar high would start (priority 4): the pause stays.
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(700);
        $this->solar(800);
        $engine = $this->engine();
        $engine->run($this->at('12:00:00'));
        self::assertSame('PAUSED', $this->state('Test EV'));
        $engine->run($this->at('12:15:00'));
        self::assertSame('PAUSED', $this->state('Test EV'));
        $stateChanges = array_filter($this->log(), static fn (array $r): bool => $r['from_state'] !== $r['to_state']);
        self::assertCount(2, $stateChanges, 'Test EV and the seeded EV-Charger-1 paused once each; the AC raises are ON -> ON');

        // Swap the numbers: now the start rule outranks the pause rule.
        $this->pdo()->exec("UPDATE rules SET priority = 50 WHERE action_key = 'PAUSE_EV_CHARGERS'");
        $this->engine()->run($this->at('12:30:00'));
        self::assertSame('ON', $this->state('Test EV'));
        $this->pdo()->exec("UPDATE rules SET priority = 1 WHERE action_key = 'PAUSE_EV_CHARGERS'");
    }

    public function testAcsGoOffInARoomEmptyForThirtyMinutesAndComeBackWhenPeopleReturn(): void
    {
        $this->addDevice('Test AC', 'HVAC', 1, 'ON');
        $this->addDevice('Test cold store', 'HVAC', 1, 'ON', true);
        $this->occupancy(1, 1, '08:00:00');
        $this->occupancy(1, 0, '10:00:00');

        $this->engine()->run($this->at('10:29:00'));
        self::assertSame('ON', $this->state('Test AC'), '29 minutes');
        $this->carbon(700); // rule 2 wants the same AC at 26 C: that must not keep it on
        $this->engine()->run($this->at('10:30:00'));
        self::assertSame('OFF', $this->state('Test AC'));
        self::assertSame('OFF', $this->state('AC-301'));
        self::assertSame('ON', $this->state('Test cold store'), 'safety-critical');
        self::assertSame('ON', $this->state('AC-Lab4'), 'no occupancy known there: not empty');
        self::assertContains('Room 301 was empty for 30 minutes', array_column($this->log(), 'reason'));

        $this->engine()->run($this->at('10:45:00'));
        self::assertSame('OFF', $this->state('Test AC'), 'stays off while the room is empty');
        $this->occupancy(1, 1, '11:00:00');
        $this->engine()->run($this->at('11:00:00'));
        self::assertSame('ON', $this->state('Test AC'), 'people are back');
        $this->occupancy(1, 0, '11:05:00');
        $this->engine()->run($this->at('11:20:00'));
        self::assertSame('ON', $this->state('Test AC'), 'a new empty spell waits 30 minutes again');
    }

    public function testTheAcOfARunningServerRackStaysOnInAnEmptyRoom(): void
    {
        $lab = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Lab 4'")->fetchColumn();
        $this->occupancy($lab, 0, '08:00:00');
        $this->occupancy(1, 0, '08:00:00');
        $this->addDevice('Test camera', 'IT_LOAD', 1, 'ON', true);
        $this->pdo()->exec("UPDATE devices SET rated_watt = 5 WHERE name = 'Test camera'");

        $this->engine()->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('AC-Lab4'), 'it cools the Server Rack');
        self::assertSame('OFF', $this->state('AC-301'), 'a camera needs no cooling');

        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Server Rack'");
        $this->engine()->run($this->at('10:15:00'));
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name = 'Server Rack'");
        self::assertSame('OFF', $this->state('AC-Lab4'), 'nothing to cool any more');
    }

    public function testTheAcComesBackWhenTheRackStartsInAnEmptyRoom(): void
    {
        $lab = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Lab 4'")->fetchColumn();
        $this->occupancy($lab, 0, '08:00:00');
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Server Rack'");
        $this->engine()->run($this->at('10:00:00'));
        self::assertSame('OFF', $this->state('AC-Lab4'));

        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name = 'Server Rack'");
        $this->engine()->run($this->at('12:30:00'));
        self::assertSame('ON', $this->state('AC-Lab4'), 'nobody comes to a server room, so the rule itself brings it back');
        $log = $this->log();
        self::assertSame('a server is running in Lab 4', end($log)['reason']);
    }

    public function testTwoSmallerRacksTogetherNeedTheAcToo(): void
    {
        $this->occupancy(1, 0, '08:00:00');
        foreach (['Test rack 1', 'Test rack 2'] as $name) {
            $this->addDevice($name, 'IT_LOAD', 1, 'ON', true);
        }
        $this->pdo()->exec("UPDATE devices SET rated_watt = 450 WHERE name LIKE 'Test rack %'");
        $this->engine()->run($this->at('10:00:00'));
        self::assertSame('ON', $this->state('AC-301'));
    }

    public function testComingAndLeavingInTheSameMinuteLeavesTheRoomEmpty(): void
    {
        $this->occupancy(1, 1, '08:00:00');
        $this->occupancy(1, 0, '08:00:00');
        self::assertSame(self::DAY . ' 08:00:00', (new RuleEngineRepository($this->pdo()))->emptySince(self::DAY . ' 10:00:00')[1] ?? null);
    }

    public function testASensorThatWentSilentIsNotBelieved(): void
    {
        $pdo = $this->pdo();
        $rules = new RuleEngineRepository($pdo);
        try {
            $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (1, 0, 'SENSOR', '" . self::DAY . " 07:00:00')");
            $pdo->exec("UPDATE zones SET sensor_seen_at = '" . self::DAY . " 11:55:00' WHERE id = 1");
            self::assertArrayHasKey(1, $rules->emptySince(self::DAY . ' 12:00:00'), 'it reported five minutes ago');
            $pdo->exec("UPDATE zones SET sensor_seen_at = '" . self::DAY . " 07:05:00' WHERE id = 1");
            self::assertArrayNotHasKey(1, $rules->emptySince(self::DAY . ' 12:00:00'), 'silent since 07:05: unknown is not empty');
            $this->occupancy(1, 0, '11:00:00');
            self::assertArrayHasKey(1, $rules->emptySince(self::DAY . ' 12:00:00'), 'a later check-out by hand counts');
        } finally {
            $pdo->exec('UPDATE zones SET sensor_seen_at = NULL WHERE id = 1');
        }
    }

    public function testAKeepOnPressedWhileTheRulesRunIsKept(): void
    {
        $id = $this->id('AC-301');
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = '" . self::DAY . " 11:00:00' WHERE id = $id");
        $states = new DeviceStateRepository($this->pdo());
        $off = static fn (string $source, string $time): bool
            => $states->changeState($id, 'ON', 'OFF', $source, null, null, false, null, self::DAY . " $time");
        self::assertFalse($off('RULE', '10:59:00'));
        self::assertFalse($off('COMFORT', '10:59:00'));
        self::assertTrue($off('RULE', '11:00:00'), 'the hour is over');
    }

    public function testOnlyAnAcARuleSwitchedOffComesBackOn(): void
    {
        $this->occupancy(1, 1, '08:00:00');
        $states = new DeviceStateRepository($this->pdo());
        foreach (['MANUAL', 'SCHEDULE', 'COMFORT', 'AFTER_HOURS'] as $source) {
            $states->changeState($this->addDevice("Test $source", 'HVAC', 1, 'ON'), 'ON', 'OFF', $source, null, null, true);
        }
        $this->addDevice('Test never on', 'HVAC', 1, 'OFF');
        $this->engine()->run($this->at('09:00:00'));
        foreach (['MANUAL', 'SCHEDULE', 'COMFORT', 'AFTER_HOURS', 'never on'] as $name) {
            self::assertSame('OFF', $this->state("Test $name"));
        }
    }

    public function testTheEmptyRoomAcRuleLeavesAManualOverrideAndADeviceKeptOnAlone(): void
    {
        $kept = $this->addDevice('Test kept', 'HVAC', 1, 'ON');
        $this->addDevice('Test hand', 'HVAC', 1, 'ON');
        $this->pdo()->exec("UPDATE devices SET override_until = '" . self::DAY . " 11:30:00' WHERE name = 'Test hand'");
        $this->occupancy(1, 0, '10:00:00');
        $pdo = $this->pdo();
        (new RuleEngine(new RuleEngineRepository($pdo), new DeviceStateRepository($pdo), new DashboardRepository($pdo),
            keptOn: static fn (string $now): array => [$kept]))->run($this->at('11:00:00'));
        self::assertSame('ON', $this->state('Test kept'), 'a schedule or a comfort setting keeps it on');
        self::assertSame('ON', $this->state('Test hand'), 'switched by hand');
        self::assertSame('OFF', $this->state('AC-301'));
    }

    public function testASatisfiedRuleHoldsItsDeviceOnTheNextTicks(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'PAUSED');
        $this->carbon(700);
        $this->pdo()->exec("INSERT INTO rules (name, condition_key, action_key, priority) VALUES ('Temp start first', 'CARBON_HIGH', 'START_DEFERRED_LOADS', 1)");
        $this->pdo()->exec("UPDATE rules SET priority = 2 WHERE action_key = 'PAUSE_EV_CHARGERS'");
        try {
            $seen = [];
            for ($minute = 0; $minute < 6; $minute++) {
                $this->engine()->run($this->at("10:0$minute:00"));
                $seen[] = $this->state('Test EV');
            }
            self::assertSame(array_fill(0, 6, 'ON'), $seen, 'priority 1 keeps the charger, priority 2 never gets it');
        } finally {
            $this->pdo()->exec("DELETE FROM rules WHERE name = 'Temp start first'");
            $this->pdo()->exec("UPDATE rules SET priority = 1 WHERE action_key = 'PAUSE_EV_CHARGERS'");
        }
    }

    public function testEveryRuleRowKeepsItsReason(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(680);
        $this->engine()->run($this->at('17:00:00'));
        $this->carbon(400);
        $this->engine()->run($this->at('20:00:00'));
        $reasons = array_values(array_unique(array_column($this->log(), 'reason')));
        sort($reasons);
        self::assertSame([
            'grid carbon was high at 680 g/kWh',
            'grid carbon was not high at 400 g/kWh',
            'was set to 24 °C because grid carbon was not high at 400 g/kWh',
            'was set to 26 °C because grid carbon was high at 680 g/kWh',
        ], $reasons);
    }

    public function testThePlacesOfOthersTakePartOnlyWhenSwitchedOn(): void
    {
        $pdo = $this->pdo();
        $lights = [];
        foreach (['In' => 1, 'Out' => 0] as $place => $on) {
            $pdo->exec("INSERT INTO sites (name, type, auto_rules) VALUES ('Test $place', 'HOME', $on)");
            $site = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO rules (site_id, name_scope, name, condition_key, action_key, priority, grace_minutes, enabled) SELECT $site, $site, name, condition_key, action_key, priority, grace_minutes, 1 FROM suggested_rules");
            foreach (['checked', 'unknown'] as $room) {
                $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Test $room', '0', 'HOME_ROOM', MD5(RAND()))");
                $zone = (int) $pdo->lastInsertId();
                $lights["$place $room"] = $this->addDevice("Test $place $room", 'LIGHTING', $zone, 'ON');
                $this->addDevice("Test EV $place $room", 'EV_CHARGER', $zone, 'PAUSED');
                if ($room === 'checked') {
                    $this->occupancy($zone, 0, '10:00:00');
                }
            }
        }
        $this->solar(900.0); // high solar says nothing about a home without panels
        try {
            SimulationEngineFactory::rules($pdo)->run($this->at('11:00:00'));
            self::assertSame('ON', $this->state('Test In checked'), 'the savings comparison and the planner stay in the UIU building');
            SimulationEngineFactory::rules($pdo, allPlaces: true)->run($this->at('11:00:00'));
            self::assertSame('OFF', $this->state('Test In checked'), 'its owner switched the rules on and everyone checked out');
            self::assertSame('ON', $this->state('Test In unknown'), 'nobody ever checked in or out: not empty');
            self::assertSame('ON', $this->state('Test Out checked'), 'not switched on: left alone');
            self::assertSame('PAUSED', $this->state('Test EV In checked'), 'no solar panels there');
            $pdo->exec("UPDATE sites SET solar_kw = 3 WHERE name LIKE 'Test %'");
            SimulationEngineFactory::rules($pdo, allPlaces: true)->run($this->at('11:01:00'));
            self::assertSame('ON', $this->state('Test EV In checked'), 'with its own panels');
            self::assertSame('PAUSED', $this->state('Test EV Out checked'));
        } finally {
            $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
            $pdo->exec("DELETE FROM zones WHERE name LIKE 'Test %'");
            $pdo->exec("DELETE FROM sites WHERE name LIKE 'Test %'");
        }
    }

    public function testADisabledRuleDoesNothing(): void
    {
        $this->addDevice('Test EV', 'EV_CHARGER', 1, 'ON');
        $this->carbon(700);
        $this->pdo()->exec('UPDATE rules SET enabled = 0');
        self::assertSame([], $this->engine()->run($this->at('10:00:00')));
        self::assertSame('ON', $this->state('Test EV'));
        self::assertSame([], $this->log());
    }

    public function testASavingsRunOfTheSeededScenarioNowSavesEnergy(): void
    {
        $pdo = $this->pdo();
        (new SimulationEngine(new SimulationRepository($pdo), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'), SimulationEngineFactory::rules($pdo)))->reset();
        $calculator = new SavingsCalculator(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SavingsRepository($pdo),
            new SettingsRepository($pdo),
            \App\Energy\Prices::create($pdo),
            SimulationEngineFactory::rules($pdo),
        );
        $result = $calculator->run();

        self::assertTrue($result['automation_available']);
        self::assertGreaterThan(0, $result['rule_decisions']);
        // Checked by hand from scenarios/uiu-weekday.csv: ACs draw 56.902 kWh in empty rooms, 50.494 of it after the
        // 30 minutes' wait, and 16.670 of that is AC-Lab4, which stays on for the Server Rack. The raised setpoint then has
        // only the running ACs left (0.984 instead of 2.191).
        // The paused EV charger holds back 20.4 kWh of charge: reported on its own, not as a saving.
        self::assertSame([204.332, 140.724, 43.208], [$result['baseline_kwh'], $result['automated_kwh'], $result['saved_kwh']]);
        self::assertSame(20.4, $result['held_back']['kwh']);
        $byAction = array_column($result['by_rule']['rules'], 'kwh', 'name');
        self::assertSame(33.824, $byAction['AC off in empty zones']);
        self::assertSame(20.4, $byAction['Pause EV chargers at high carbon']);
        self::assertSame(8.4, $byAction['Lights off in empty zones']);
        self::assertSame(0.984, $byAction['Raise AC setpoint at high carbon']);
        self::assertNull($result['by_rule']['combined'], 'an AC two rules acted on is split between them');

        $pdo->exec("UPDATE rules SET enabled = 0 WHERE action_key IN ('AC_OFF_EMPTY', 'AC_ON_RETURN')");
        $without = $calculator->run();
        self::assertSame([204.332, 173.341, 10.591], [$without['baseline_kwh'], $without['automated_kwh'], $without['saved_kwh']], 'the other rules decide as before');
        fwrite(STDERR, sprintf("\nsavings: baseline %.3f kWh, automated %.3f kWh, saved %.3f kWh\n", $result['baseline_kwh'], $result['automated_kwh'], $result['saved_kwh']));
    }
}
