<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Models\User;
use App\Repositories\AfterHoursRepository;
use App\Repositories\AlertRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Services\AfterHoursService;
use App\Services\AlertService;
use App\Services\DeviceStateMachine;
use App\Services\DeviceToggleService;
use App\Simulation\NoRules;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use PDO;

/**
 * SCRUM-122 review follow-ups: a simulation reset ends the after-hours alerts, an alert is claimed
 * before its device is switched (and put back when the switch is refused), and the alerts list names
 * who answered only to those who may answer.
 */
final class AfterHoursFollowupsTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21'; // a Monday
    private const OWNER = 'owner@after-hours-followups.test';
    private const ADMIN = 'admin@after-hours-followups.test';
    /** @var list<array<string, mixed>>|null */
    private static ?array $seedDevices = null;
    private User $superAdmin;
    private User $admin;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until, auto_off_after_hours FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ?, auto_off_after_hours = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['auto_off_after_hours'], $row['id']]);
        }
        $pdo->exec("DELETE FROM devices WHERE name LIKE 'Test %'");
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM site_hours');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('DELETE FROM alerts');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec("UPDATE settings SET setting_value = '30' WHERE setting_key = 'after_hours_grace_minutes'");
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE safety_critical = 0");
        $pdo->exec("UPDATE devices SET state = 'ON', auto_off_after_hours = 1 WHERE name = 'Lights-301'");
        $this->setTime('18:30:00');
        $this->superAdmin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00'); // CR-002: the UIU account runs the UIU Space
        $this->admin = $this->user(self::ADMIN, 'Night Manager');
    }

    protected function tearDown(): void
    {
        $this->setTime('00:00:00');
        $this->pdo()->exec("DELETE FROM alerts WHERE type = 'AFTER_HOURS'");
    }

    private function setTime(string $time): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " $time', running = 0 WHERE id = 1");
    }

    private function time(string $clock): string
    {
        return self::DAY . ' ' . $clock;
    }

    private function user(string $email, string $name): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES (?, ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$name, $email]);
        return new User((int) $pdo->lastInsertId(), $name, $email, 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
    }

    private function service(?DeviceStateRepository $states = null): AfterHoursService
    {
        $pdo = $this->pdo();
        $states ??= new DeviceStateRepository($pdo);
        $settings = new SettingsRepository($pdo);
        return new AfterHoursService(
            new AfterHoursRepository($pdo),
            $settings,
            $states,
            new DeviceToggleService($states, $settings),
            new ClockRepository($pdo),
            new SiteRepository($pdo),
            new DeviceStateMachine(static function (string $line): void {
            }),
        );
    }

    private function deviceId(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function deviceState(string $name): string
    {
        $stmt = $this->pdo()->prepare('SELECT state FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (string) $stmt->fetchColumn();
    }

    /** @return array<string, mixed> */
    private function alert(int $id): array
    {
        return $this->pdo()->query("SELECT action_status, deadline, keep_until, answered_by, answered_at FROM alerts WHERE id = $id")->fetch();
    }

    private function raise(string $device, ?string $deadline = null, string $status = 'PENDING', ?string $keepUntil = null): int
    {
        $this->pdo()->prepare(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status, deadline, keep_until)
             VALUES (?, 'AFTER_HOURS', 'INFO', ?, ?, ?, ?, ?)"
        )->execute([$this->deviceId($device), "$device is ON outside working hours", $this->time('18:30:00'), $status, $deadline, $keepUntil]);
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * A state repository that runs $before ahead of every switch, or refuses every switch.
     *
     * @param \Closure(): void $before
     */
    private function statesThat(\Closure $before, bool $refuse = false): DeviceStateRepository
    {
        return new class ($this->pdo(), $before, $refuse) extends DeviceStateRepository {
            public function __construct(PDO $pdo, private readonly \Closure $before, private readonly bool $refuse)
            {
                parent::__construct($pdo);
            }

            public function changeState(int $deviceId, string $from, string $to, string $source, ?int $userId, ?int $overrideMinutes,
                bool $mayStopSafetyCritical, ?int $ruleId = null, ?string $simTime = null, ?string $reason = null): bool
            {
                ($this->before)();
                return !$this->refuse
                    && parent::changeState($deviceId, $from, $to, $source, $userId, $overrideMinutes, $mayStopSafetyCritical, $ruleId, $simTime, $reason);
            }
        };
    }

    // Fix 1: a simulation reset ends the after-hours alerts.

    public function testResetResolvesUnansweredAlertsAndEndsKeepOn(): void
    {
        $this->setTime('23:50:00');
        $lateAlert = $this->raise('Lights-301', '2026-12-22 00:20:00'); // a deadline the replay never reaches
        $tomorrow = $this->raise('Projector-301', null, 'KEPT_ON', '2026-12-22 09:00:00');
        $tonight = $this->raise('AC-301', null, 'KEPT_ON', $this->time('21:00:00'));
        $over = $this->raise('AC-302', null, 'KEPT_ON', '2026-12-20 21:00:00'); // ended yesterday: left as it was

        $state = SimulationEngineFactory::create($this->pdo(), false)->reset();

        self::assertSame($this->time('00:00:00'), $state['sim_time']);
        self::assertSame('RESOLVED', $this->alert($lateAlert)['action_status']);
        self::assertSame(['KEPT_ON', $this->time('00:00:00')], [$this->alert($tomorrow)['action_status'], $this->alert($tomorrow)['keep_until']],
            'Keep on until tomorrow ends at the reset');
        self::assertSame($this->time('00:00:00'), $this->alert($tonight)['keep_until'], 'a Keep on later today ends too');
        self::assertSame('2026-12-20 21:00:00', $this->alert($over)['keep_until']);
        self::assertSame([], (new AfterHoursRepository($this->pdo()))->keptOn($this->time('00:15:00')));

        $result = $this->service()->tick($this->time('00:15:00'));
        self::assertSame(1, $result['raised'], 'the replay asks about the light again');
    }

    public function testTheSuggestedKeepOnTimeIsTwoHoursFromNowNotFromTheAlert(): void
    {
        $lights = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lights-301'")->fetchColumn();
        $this->pdo()->prepare("INSERT INTO alerts (device_id, type, severity, message, action_status, sim_time)
            VALUES (?, 'AFTER_HOURS', 'INFO', 'x', 'PENDING', ?)")->execute([$lights, self::DAY . ' 00:15:00']);
        $this->setTime('03:15:00');
        $rows = $this->service()->pending($this->superAdmin);
        self::assertSame(['05:15'], array_column($rows, 'suggested_until'));
        $this->setTime('23:30:00');
        self::assertSame('01:30', $this->service()->pending($this->superAdmin)[0]['suggested_until']);
    }

    public function testResetMarksTheReplayedDaysAlertsAsReadButNotThoseOfRealEquipment(): void
    {
        $add = $this->pdo()->prepare("INSERT INTO alerts (type, severity, message, sim_time) VALUES (?, 'WARNING', ?, ?)");
        $add->execute(['LONG_RUNTIME', 'today', self::DAY . ' 09:00:00']);
        $add->execute(['LONG_RUNTIME', 'yesterday', '2026-12-20 09:00:00']);
        $add->execute(['SENSOR_SILENT', 'sensor', self::DAY . ' 09:00:00']);
        SimulationEngineFactory::create($this->pdo())->reset();
        $unread = $this->pdo()->query('SELECT message FROM alerts WHERE is_read = 0 ORDER BY message')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['sensor', 'yesterday'], $unread);
        self::assertSame(3, (int) $this->pdo()->query('SELECT COUNT(*) FROM alerts')->fetchColumn(), 'kept as history');
    }

    public function testResetClearsManualOverridesSetInTheReplayedDay(): void
    {
        // A person switched Lights-301 at 17:00 in the earlier run: the override runs to 18:00 of the same day.
        $this->pdo()->exec("UPDATE devices SET override_until = '" . $this->time('18:00:00') . "' WHERE name = 'Lights-301'");
        $this->pdo()->exec("UPDATE devices SET override_until = '2026-12-20 18:00:00' WHERE name = 'AC-301'");

        SimulationEngineFactory::create($this->pdo(), false)->reset();

        $override = $this->pdo()->query("SELECT name, override_until FROM devices WHERE name IN ('Lights-301', 'AC-301') ORDER BY name")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        self::assertNull($override['Lights-301'], 'after the clock goes back to 00:00 the rules may act on the device again');
        self::assertSame('2026-12-20 18:00:00', $override['AC-301'], 'an override that already ended is left as it was');
    }

    /** A door code scanned in a rehearsal kept its room in use in every replay after it. */
    public function testResetForgetsTheDoorCodeCheckInsOfTheReplayedDay(): void
    {
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES
            (1, 1, 'QR', '" . $this->time('09:00:00') . "'), (1, 1, 'QR', '2026-12-20 09:00:00')");
        SimulationEngineFactory::create($this->pdo(), false)->reset();
        self::assertSame(['2026-12-20 09:00:00'], $this->pdo()->query("SELECT sim_time FROM occupancy_log WHERE source = 'QR'")->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testResetInLiveModeIsRefusedAndTheSavingsReplayLeavesAlertsAlone(): void
    {
        $alert = $this->raise('Lights-301', $this->time('19:00:00'));
        $kept = $this->raise('Projector-301', null, 'KEPT_ON', $this->time('21:00:00'));
        try {
            SimulationEngineFactory::create($this->pdo(), true)->reset();
            self::fail('reset in live mode');
        } catch (ConflictException) {
        }
        self::assertSame('PENDING', $this->alert($alert)['action_status'], 'live mode: nothing changes');

        // The savings replays build an engine without alerts: a reset there must not touch them.
        $replay = new SimulationEngine(new SimulationRepository($this->pdo()), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'), new NoRules(), null, false);
        $replay->reset();
        self::assertSame('PENDING', $this->alert($alert)['action_status']);
        self::assertSame($this->time('21:00:00'), $this->alert($kept)['keep_until']);
    }

    // Fix 2: claim the alert, then switch; put it back when the switch is refused.

    public function testTurnOffClaimsTheAlertBeforeSwitchingSoASecondAnswerIsRefused(): void
    {
        $alert = $this->raise('Lights-301');
        $other = $this->superAdmin; // CR-002: only the UIU account answers, so the second answer is its second tab
        $seen = [];
        $states = null;
        $states = $this->statesThat(function () use ($alert, $other, &$seen, &$states): void {
            $seen[] = $this->alert($alert)['action_status'];
            if (count($seen) === 1) {
                try {
                    $this->service($states)->answer($alert, 'TURN_OFF', null, $other); // a second answer, at the same moment
                    $seen[] = 'second answer accepted';
                } catch (ConflictException) {
                    $seen[] = 'second answer refused';
                }
            }
        });

        $out = $this->service($states)->answer($alert, 'TURN_OFF', null, $this->superAdmin);

        self::assertSame('TURNED_OFF', $out['action_status']);
        self::assertSame(['TURNED_OFF', 'second answer refused'], $seen, 'claimed before the switch; one switch only');
        self::assertSame('OFF', $this->deviceState('Lights-301'));
        self::assertSame($this->superAdmin->id, (int) $this->alert($alert)['answered_by']);
        self::assertSame(1, (int) $this->pdo()->query('SELECT COUNT(*) FROM device_state_log')->fetchColumn());
    }

    public function testARefusedTurnOffPutsTheAlertBack(): void
    {
        $alert = $this->raise('Lights-301');
        $refusing = $this->statesThat(static function (): void {
        }, true);
        try {
            $this->service($refusing)->answer($alert, 'TURN_OFF', null, $this->superAdmin);
            self::fail('the refused switch was reported as done');
        } catch (ConflictException) {
        }
        self::assertSame(['PENDING', null, null, null], [
            $this->alert($alert)['action_status'], $this->alert($alert)['keep_until'], $this->alert($alert)['answered_by'], $this->alert($alert)['answered_at'],
        ]);
        self::assertSame('ON', $this->deviceState('Lights-301'));

        self::assertSame('TURNED_OFF', $this->service()->answer($alert, 'TURN_OFF', null, $this->superAdmin)['action_status'], 'it can be answered again');
        self::assertSame('OFF', $this->deviceState('Lights-301'));
    }

    public function testTheTickClaimsBeforeSwitchingAndReopensWhenRefused(): void
    {
        $alert = $this->raise('Lights-301', $this->time('19:00:00'));
        $seen = [];
        $recording = $this->statesThat(function () use ($alert, &$seen): void {
            $seen[] = $this->alert($alert)['action_status'];
        });
        $refusing = $this->statesThat(static function (): void {
        }, true);

        $result = $this->service($refusing)->tick($this->time('19:15:00'));
        self::assertSame(0, $result['switched_off']);
        self::assertSame(0, $result['raised'], 'the reopened alert still waits: no second one');
        self::assertSame(['PENDING', null], [$this->alert($alert)['action_status'], $this->alert($alert)['answered_by']]);
        self::assertSame('ON', $this->deviceState('Lights-301'));

        $result = $this->service($recording)->tick($this->time('19:16:00'));
        self::assertSame(1, $result['switched_off']);
        self::assertSame(['AUTO_OFF'], $seen, 'claimed before the switch');
        self::assertSame('AUTO_OFF', $this->alert($alert)['action_status']);
        self::assertSame('OFF', $this->deviceState('Lights-301'));
    }

    // Fix 4: the alerts list names who answered only to those who may answer.

    public function testTheAlertsListHidesWhoAnsweredForAPlaceTheViewerMayNotManage(): void
    {
        $owner = $this->user(self::OWNER, 'Shop Owner');
        $pdo = $this->pdo();
        $sites = new SiteRepository($pdo);
        $site = $sites->createSite('Followups shop', 'OFFICE_FLOOR', $owner->id);
        $unit = $sites->createUnit($sites->createFloor($site, 'Ground', 1), 'Shop', 'SHOP');
        $pdo->prepare("INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) VALUES (?, ?, 'Test Followups floor', 'G', 'OFFICE', '', MD5(RAND()))")
            ->execute([$site, $unit]);
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, 'Test Followups sign', 'LIGHTING', 50, 'ON')")
            ->execute([(int) $pdo->lastInsertId()]);
        $campus = $this->raise('Lights-301');
        $shop = $this->raise('Test Followups sign');
        $repo = new AfterHoursRepository($pdo);
        $repo->close($campus, 'TURNED_OFF', $this->admin->id);
        $repo->close($shop, 'KEPT_ON', $owner->id, $this->time('21:00:00'));

        $service = new AlertService(new AlertRepository($pdo));
        $names = static fn (array $list): array => array_column($list, 'answered_by', 'device_name');

        // CR-002: who answered is named only to the owner of that Space (this list is unscoped, as in the jobs).
        self::assertSame(['Test Followups sign' => null, 'Lights-301' => null], $names($service->list(50, false, $this->admin)),
            'a User who owns neither Space sees no names');
        self::assertSame(['Test Followups sign' => 'Shop Owner', 'Lights-301' => null], $names($service->list(50, false, $owner)));
        self::assertSame(['Test Followups sign' => null, 'Lights-301' => 'Night Manager'], $names($service->list(50, false, $this->superAdmin)));
        $hidden = $service->list(50, false, $this->admin)[0];
        self::assertSame(['KEPT_ON', $this->time('21:00:00')], [$hidden['action_status'], $hidden['keep_until']], 'the rest of the answer stays');
        self::assertSame(['id', 'device_id', 'device_name', 'type', 'severity', 'message', 'is_read', 'sim_time', 'created_at',
            'action_status', 'deadline', 'keep_until', 'answered_by'], array_keys($hidden), 'no internal fields');
    }
}
