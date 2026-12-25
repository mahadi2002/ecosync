<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\ActivityRepository;
use App\Repositories\AfterHoursRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\ClockRepository;
use App\Repositories\SiteRepository;
use App\Services\ActivityService;
use App\Services\AfterHoursService;
use App\Services\DeviceStateMachine;
use App\Services\DeviceToggleService;
use App\Simulation\SimulationEngineFactory;

/**
 * SCRUM-122: one alert per device that is on after hours, Turn off and Keep on, the switch-off when
 * nobody answers (marked devices only, never a safety-critical one), per-site hours and permissions.
 */
final class AfterHoursServiceTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21'; // a Monday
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
        $this->setTime('18:30:00');
        $this->superAdmin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00'); // CR-002: the UIU account runs the UIU Space
        $this->admin = $this->user('admin@after-hours.test');
    }

    protected function tearDown(): void
    {
        $this->setTime('00:00:00');
    }

    private function setTime(string $time, string $day = self::DAY): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '$day $time', running = 0 WHERE id = 1");
    }

    private function user(string $email): User
    {
        $pdo = $this->pdo();
        $pdo->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Night Manager', ?, 'x', 'USER', 'ACTIVE')")
            ->execute([$email]);
        return new User((int) $pdo->lastInsertId(), 'Night Manager', $email, 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00');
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

    /** Only Lights-301 on, apart from the always-on safety-critical devices. */
    private function onlyTheLightAndTheRack(): int
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE safety_critical = 0");
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE name IN ('Lights-301', 'Server Rack', 'Network Switch')");
        return $this->id('Lights-301');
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

    /** @return list<array<string, mixed>> */
    private function alerts(): array
    {
        return $this->pdo()->query(
            "SELECT a.id, d.name AS device, a.action_status, a.deadline, a.keep_until, a.answered_by, a.is_read
             FROM alerts a JOIN devices d ON d.id = a.device_id WHERE a.type = 'AFTER_HOURS' ORDER BY a.id"
        )->fetchAll();
    }

    private function at(string $time, string $day = self::DAY): string
    {
        return "$day $time";
    }

    public function testALightOnAfterHoursGetsOneAlertAndTurnOffLogsWhoDidIt(): void
    {
        $light = $this->onlyTheLightAndTheRack();
        $service = $this->service();

        self::assertSame(0, $service->tick($this->at('17:30:00'))['raised'], 'inside working hours');
        self::assertSame(1, $service->tick($this->at('18:30:00'))['raised'], 'the safety-critical rack and switch get none');
        self::assertSame(0, $service->tick($this->at('18:45:00'))['raised'], 'one alert while it waits for an answer');
        $alert = $this->alerts()[0];
        self::assertSame(['Lights-301', 'PENDING', null], [$alert['device'], $alert['action_status'], $alert['deadline']], 'not marked: no deadline');
        self::assertSame(['Lights-301'], array_column($service->pending($this->superAdmin), 'device'));

        $out = $service->answer((int) $alert['id'], 'TURN_OFF', null, $this->superAdmin);
        self::assertSame('TURNED_OFF', $out['action_status']);
        self::assertSame('OFF', $this->state('Lights-301'));
        $log = $this->pdo()->query("SELECT source, user_id, to_state FROM device_state_log WHERE device_id = $light")->fetchAll();
        self::assertSame([['source' => 'MANUAL', 'user_id' => $this->superAdmin->id, 'to_state' => 'OFF']], $log);
        $closed = $this->alerts()[0];
        self::assertSame(['TURNED_OFF', $this->superAdmin->id, 1], [$closed['action_status'], $closed['answered_by'], $closed['is_read']]);
        $feed = (new ActivityService(new ActivityRepository($this->pdo())))->feed(null, null)['items'];
        self::assertSame('UIU Building changed Lights-301: ON to OFF', $feed[0]['text']);

        $this->expectException(ConflictException::class);
        $service->answer((int) $alert['id'], 'TURN_OFF', null, $this->superAdmin);
    }

    public function testKeepOnUntilNinePmThenANewAlertAppears(): void
    {
        $this->onlyTheLightAndTheRack();
        $service = $this->service();
        $service->tick($this->at('18:30:00'));
        $out = $service->answer((int) $this->alerts()[0]['id'], 'KEEP_ON', '21:00', $this->superAdmin);
        self::assertSame(['KEPT_ON', self::DAY . ' 21:00:00'], [$out['action_status'], $out['keep_until']]);

        self::assertSame(0, $service->tick($this->at('20:59:00'))['raised'], 'kept on until 21:00');
        self::assertSame(1, $service->tick($this->at('21:00:00'))['raised'], 'still on at 21:00: asked again');
        self::assertSame(['KEPT_ON', 'PENDING'], array_column($this->alerts(), 'action_status'));
        self::assertSame('ON', $this->state('Lights-301'), 'keeping it on never switched it');
    }

    public function testKeepOnUntilTomorrowAndAnEarlierTimeMeansTheNextDay(): void
    {
        $this->onlyTheLightAndTheRack();
        $service = $this->service();
        $service->tick($this->at('18:30:00'));
        $out = $service->answer((int) $this->alerts()[0]['id'], 'KEEP_ON', 'TOMORROW', $this->superAdmin);
        self::assertSame('2026-12-22 09:00:00', $out['keep_until'], 'when work starts again');

        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name = 'Projector-301'");
        $service->tick($this->at('18:40:00'));
        $projector = $this->alerts()[1];
        $out = $service->answer((int) $projector['id'], 'KEEP_ON', '07:00', $this->superAdmin);
        self::assertSame('2026-12-22 07:00:00', $out['keep_until'], '07:00 has passed today, so tomorrow');
    }

    public function testNobodyAnswersThirtyMinutesSoMarkedDevicesGoOffAndTheRackStaysOn(): void
    {
        $this->onlyTheLightAndTheRack();
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE name = 'Projector-301'");
        $pdo->exec("UPDATE devices SET auto_off_after_hours = 1 WHERE name IN ('Lights-301', 'Server Rack')"); // the rack's mark must not matter
        $service = $this->service();

        $service->tick($this->at('18:30:00'));
        $byDevice = array_column($this->alerts(), 'deadline', 'device');
        self::assertSame(['Lights-301' => self::DAY . ' 19:00:00', 'Projector-301' => null], $byDevice);

        self::assertSame(0, $service->tick($this->at('18:59:00'))['switched_off']);
        self::assertSame('ON', $this->state('Lights-301'));
        $result = $service->tick($this->at('19:00:00'));
        self::assertSame(1, $result['switched_off']);
        self::assertSame('OFF', $this->state('Lights-301'), 'marked and not answered: off');
        self::assertSame('ON', $this->state('Projector-301'), 'not marked: stays on, still asked');
        self::assertSame('ON', $this->state('Server Rack'), 'safety-critical: never');
        self::assertSame(['AUTO_OFF', 'PENDING'], array_column($this->alerts(), 'action_status'));

        $log = $pdo->query("SELECT source, user_id, sim_time FROM device_state_log WHERE device_id = {$this->id('Lights-301')}")->fetchAll();
        self::assertSame([['source' => 'AFTER_HOURS', 'user_id' => null, 'sim_time' => self::DAY . ' 19:00:00']], $log);
        $feed = (new ActivityService(new ActivityRepository($pdo)))->feed(null, null)['items'];
        self::assertSame(['after_hours', 'After hours: nobody answered, so Lights-301 was switched off'], [$feed[0]['kind'], $feed[0]['text']]);
    }

    public function testAManualOverrideHoldsOffTheAutoSwitchOffUntilItEnds(): void
    {
        $this->onlyTheLightAndTheRack();
        // Someone switched the light on by hand at 18:30: their 60-minute override runs to 19:30.
        $this->pdo()->exec("UPDATE devices SET auto_off_after_hours = 1, override_until = '" . self::DAY . " 19:30:00' WHERE name = 'Lights-301'");
        $service = $this->service();

        $service->tick($this->at('18:30:00'));
        self::assertSame(self::DAY . ' 19:30:00', $this->alerts()[0]['deadline'], 'the wait ends with the override, not 30 minutes from now');
        self::assertSame(0, $service->tick($this->at('19:00:00'))['switched_off']);
        self::assertSame('ON', $this->state('Lights-301'), 'the person asked for it: no switch-off inside their override');
        self::assertSame(1, $service->tick($this->at('19:30:00'))['switched_off']);
        self::assertSame('OFF', $this->state('Lights-301'));
    }

    public function testAGraceOfZeroNeverSwitchesOff(): void
    {
        $this->onlyTheLightAndTheRack();
        $this->pdo()->exec("UPDATE devices SET auto_off_after_hours = 1 WHERE name = 'Lights-301'");
        $this->pdo()->exec("UPDATE settings SET setting_value = '0' WHERE setting_key = 'after_hours_grace_minutes'");
        $service = $this->service();
        $service->tick($this->at('18:30:00'));
        self::assertNull($this->alerts()[0]['deadline']);
        self::assertSame(0, $service->tick($this->at('23:00:00'))['switched_off']);
        self::assertSame('ON', $this->state('Lights-301'));
    }

    public function testAnAlertIsResolvedWhenTheDeviceGoesOffOrWorkBegins(): void
    {
        $this->onlyTheLightAndTheRack();
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE name = 'Projector-301'");
        $service = $this->service();
        $service->tick($this->at('18:30:00'));
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Lights-301'");
        self::assertSame(1, $service->tick($this->at('18:31:00'))['resolved'], 'switched off some other way');
        self::assertSame(1, $service->tick($this->at('09:00:00', '2026-12-22'))['resolved'], 'work began');
        self::assertSame(['RESOLVED', 'RESOLVED'], array_column($this->alerts(), 'action_status'));
        $this->expectException(ConflictException::class);
        $service->answer((int) $this->alerts()[0]['id'], 'KEEP_ON', '21:00', $this->superAdmin);
    }

    public function testEachSiteUsesItsOwnHoursAndDays(): void
    {
        $pdo = $this->pdo();
        $this->onlyTheLightAndTheRack();
        $sites = new SiteRepository($pdo);
        $site = $sites->createSite('Owner shop', 'OFFICE_FLOOR', $this->admin->id);
        $unit = $sites->createUnit($sites->createFloor($site, 'Ground', 1), 'Shop', 'SHOP');
        $pdo->prepare("INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) VALUES (?, ?, 'Test Shop floor', 'G', 'OFFICE', '', MD5(RAND()))")
            ->execute([$site, $unit]);
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, 'Test Shop sign', 'LIGHTING', 50, 'ON')")
            ->execute([(int) $pdo->lastInsertId()]);

        $saved = $this->service()->saveSiteHours($site, ['work_start' => '10:00', 'work_end' => '20:00', 'work_days' => ['SAT', 'MON'], 'grace_minutes' => 15], $this->admin);
        $split = $this->service()->saveSiteHours($site, ['work_start' => '10:00', 'work_end' => '20:00', 'work_days' => ['SAT', 'MON'], 'grace_minutes' => 15, 'more' => [['days' => ['FRI'], 'work_start' => '10:00', 'work_end' => '12:00']]], $this->admin);
        self::assertSame([['days' => ['FRI'], 'work_start' => '10:00', 'work_end' => '12:00']], $split['more']);
        self::assertSame([], $saved['more']);
        self::assertSame([true, '10:00', '20:00', ['MON', 'SAT'], 15, true], [$saved['own_hours'], $saved['work_start'], $saved['work_end'], $saved['work_days'], $saved['grace_minutes'], $saved['can_manage']]);

        $this->service()->tick($this->at('18:30:00'));
        self::assertSame(['Lights-301'], array_column($this->alerts(), 'device'), 'the shop is open until 20:00');
        $this->service()->tick($this->at('11:00:00', '2026-12-22'));
        self::assertContains('Test Shop sign', array_column($this->alerts(), 'device'), 'Tuesday is not a shop day');

        try {
            $this->service()->siteSettings(1, $this->admin);
            self::fail("CR-002: another User's Space is not there");
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }
        $pilot = $this->service()->siteSettings(1, $this->superAdmin);
        self::assertSame([false, '09:00', '18:00', 30, true], [$pilot['own_hours'], $pilot['work_start'], $pilot['work_end'], $pilot['grace_minutes'], $pilot['can_manage']]);
    }

    public function testWhoMaySetHoursAndMarksAndWhatIsValid(): void
    {
        try {
            $this->service()->saveSiteHours(1, ['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['MON']], $this->admin);
            self::fail('an admin changed the pilot site hours');
        } catch (NotFoundException) {
        }
        $this->service()->saveSiteHours(1, ['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['MON']], $this->superAdmin);

        foreach ([
            [['work_start' => '8:00', 'work_end' => '17:00', 'work_days' => ['MON']], 'Working hours must be times'],
            [['work_start' => '08:00', 'work_end' => '08:00', 'work_days' => ['MON']], 'start and end at different times'],
            [['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => []], 'Choose at least one working day'],
            [['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['FUNDAY']], 'Choose at least one working day'],
            [['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['MON'], 'grace_minutes' => 1441], 'from 0 to 1440'],
            [['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['MON'], 'grace_minutes' => '30'], 'from 0 to 1440'],
            [['work_start' => '08:00', 'work_end' => '17:00', 'work_days' => ['MON'], 'grace_minutes' => null], 'from 0 to 1440'],
        ] as [$body, $message]) {
            try {
                $this->service()->saveSiteHours(1, $body, $this->superAdmin);
                self::fail("accepted: $message");
            } catch (ValidationException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        try {
            $this->service()->setAutoOff($this->id('Lights-301'), true, $this->admin);
            self::fail('an admin marked a pilot device');
        } catch (NotFoundException) {
        }
        $this->service()->setAutoOff($this->id('Lights-301'), true, $this->superAdmin);
        self::assertSame(1, (int) $this->pdo()->query("SELECT auto_off_after_hours FROM devices WHERE name = 'Lights-301'")->fetchColumn());
        try {
            $this->service()->setAutoOff($this->id('Server Rack'), true, $this->superAdmin);
            self::fail('a safety-critical device was marked');
        } catch (ValidationException $e) {
            self::assertStringContainsString('never switched off after hours', $e->getMessage());
        }
        $this->expectException(NotFoundException::class);
        $this->service()->siteSettings(999999, $this->superAdmin);
    }

    public function testBadAnswersAreRefused(): void
    {
        $this->onlyTheLightAndTheRack();
        $service = $this->service();
        $service->tick($this->at('18:30:00'));
        $id = (int) $this->alerts()[0]['id'];
        foreach ([['SNOOZE', null, 'action must be'], ['KEEP_ON', '25:00', 'until must be'], ['KEEP_ON', null, 'until must be']] as [$action, $until, $message]) {
            try {
                $service->answer($id, $action, $until, $this->superAdmin);
                self::fail("accepted $action");
            } catch (ValidationException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->pdo()->exec("INSERT INTO alerts (device_id, type, severity, message) VALUES ({$this->id('Lights-301')}, 'EMPTY_ZONE', 'INFO', 'x')");
        try {
            $service->answer((int) $this->pdo()->lastInsertId(), 'TURN_OFF', null, $this->superAdmin);
            self::fail('answered an empty-room alert');
        } catch (ValidationException) {
        }
        $this->expectException(NotFoundException::class);
        $service->answer(999999, 'TURN_OFF', null, $this->superAdmin);
    }

    public function testADeviceItsScheduleWantsOnIsNotAskedAbout(): void
    {
        // SCRUM-121 meets SCRUM-122: a light on from dusk to dawn is on after hours on purpose.
        $pdo = $this->pdo();
        $this->onlyTheLightAndTheRack();
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE name = 'Projector-301'");
        $pdo->exec("UPDATE devices SET auto_off_after_hours = 1 WHERE name IN ('Lights-301', 'Projector-301')");
        $pdo->exec('DELETE FROM device_schedules');
        (new \App\Repositories\ScheduleRepository($pdo))->save($this->id('Lights-301'), ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'], 'DUSK', 'DAWN', true, 1);
        $service = SimulationEngineFactory::afterHours($pdo); // wired with the schedules, as in the tick

        $service->tick($this->at('18:30:00'));
        self::assertSame(['Projector-301'], array_column($this->alerts(), 'device'), 'only the unscheduled one is asked about');
        $service->tick($this->at('19:00:00'));
        self::assertSame('ON', $this->state('Lights-301'), 'the schedule keeps it on; the after-hours timer leaves it');
        self::assertSame('OFF', $this->state('Projector-301'), 'marked, unscheduled, unanswered: off');
        $pdo->exec('DELETE FROM device_schedules');
    }

    public function testTheTickRaisesAndSwitchesOffThroughTheEngine(): void
    {
        $pdo = $this->pdo();
        $this->onlyTheLightAndTheRack();
        $pdo->exec("UPDATE devices SET auto_off_after_hours = 1 WHERE name = 'Lights-301'");
        $this->setTime('18:00:00');
        $engine = SimulationEngineFactory::create($pdo, false);

        $engine->step(15); // 18:15: asked, deadline 18:45
        self::assertSame(['PENDING'], array_column($this->alerts(), 'action_status'));
        $engine->step(30); // 18:45: nobody answered
        self::assertSame('OFF', $this->state('Lights-301'));
        self::assertSame(['AUTO_OFF'], array_column($this->alerts(), 'action_status'));
        self::assertSame('ON', $this->state('Server Rack'));
    }

    /** A place set up by $owner with one device, Test Shop sign, ON. Returns the device id. */
    private function shopOf(User $owner): int
    {
        $pdo = $this->pdo();
        $sites = new SiteRepository($pdo);
        $site = $sites->createSite('Owner shop', 'OFFICE_FLOOR', $owner->id);
        $unit = $sites->createUnit($sites->createFloor($site, 'Ground', 1), 'Shop', 'SHOP');
        $pdo->prepare("INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) VALUES (?, ?, 'Test Shop floor', 'G', 'OFFICE', '', MD5(RAND()))")
            ->execute([$site, $unit]);
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, 'Test Shop sign', 'LIGHTING', 50, 'ON')")
            ->execute([(int) $pdo->lastInsertId()]);
        return (int) $pdo->lastInsertId();
    }

    public function testOnlyThePlacesOwnerSeesAndAnswersItsAlerts(): void
    {
        $this->onlyTheLightAndTheRack();
        $owner = $this->user('owner@after-hours.test');
        $this->shopOf($owner);
        $this->service()->tick($this->at('18:30:00'));
        $byDevice = array_column($this->alerts(), 'id', 'device');
        $shopAlert = (int) $byDevice['Test Shop sign'];

        // CR-002: another User sees neither the campus alert nor the shop's, and may not answer for the shop.
        self::assertSame([], array_column($this->service()->pending($this->admin), 'device'));
        self::assertSame(['Lights-301'], array_column($this->service()->pending($this->superAdmin), 'device'), 'the UIU account sees the campus one only');
        self::assertArrayNotHasKey('created_by', $this->service()->pending($this->superAdmin)[0], 'no internal fields in the answer');
        try {
            $this->service()->answer($shopAlert, 'TURN_OFF', null, $this->admin);
            self::fail('another user switched off the shop sign');
        } catch (NotFoundException) {
        }
        self::assertSame('ON', $this->state('Test Shop sign'));

        // The owner sees it and answers; the UIU account does not see it.
        self::assertContains('Test Shop sign', array_column($this->service()->pending($owner), 'device'));
        self::assertNotContains('Test Shop sign', array_column($this->service()->pending($this->superAdmin), 'device'));
        self::assertSame('KEPT_ON', $this->service()->answer($shopAlert, 'KEEP_ON', '21:00', $owner)['action_status']);
        // Campus alerts stay open to staff, as switching campus devices is.
        self::assertSame('TURNED_OFF', $this->service()->answer((int) $byDevice['Lights-301'], 'TURN_OFF', null, $this->superAdmin)['action_status']);
    }

    /** Runs $sql at the last moment before the device named $device is switched. */
    private function atTheSwitchOf(string $device, string $sql): DeviceStateRepository
    {
        return new class ($this->pdo(), $this->id($device), $sql) extends DeviceStateRepository {
            public function __construct(private readonly \PDO $db, private readonly int $device, private readonly string $sql)
            {
                parent::__construct($db);
            }

            public function changeState(int $deviceId, string $from, string $to, string $source, ?int $userId, ?int $overrideMinutes,
                bool $mayStopSafetyCritical, ?int $ruleId = null, ?string $simTime = null, ?string $reason = null): bool
            {
                if ($deviceId === $this->device) {
                    $this->db->exec($this->sql);
                }
                return parent::changeState($deviceId, $from, $to, $source, $userId, $overrideMinutes, $mayStopSafetyCritical, $ruleId, $simTime, $reason);
            }
        };
    }

    /** Room 301 with only its lights and its AC on, both asked about. Its id. */
    private function room301Asked(): int
    {
        $this->pdo()->exec("UPDATE devices SET state = IF(name IN ('Lights-301', 'AC-301'), 'ON', 'OFF'), override_until = NULL");
        $this->service()->tick($this->at('18:30:00'));
        self::assertCount(2, $this->alerts());
        return (int) $this->pdo()->query("SELECT zone_id FROM devices WHERE name = 'Lights-301'")->fetchColumn();
    }

    public function testADeviceMarkedSafetyCriticalWhileItsRoomIsTurnedOffStaysOn(): void
    {
        $room = $this->room301Asked();
        // Marked while the first device of the two is switched, and at the very moment of its own switch.
        foreach (['AC-301', 'Lights-301'] as $moment) {
            foreach (['after hours', 'room off'] as $way) {
                $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL, safety_critical = 0 WHERE name IN ('Lights-301', 'AC-301')");
                $this->pdo()->exec("UPDATE alerts SET action_status = 'PENDING'");
                $states = $this->atTheSwitchOf($moment, "UPDATE devices SET safety_critical = 1 WHERE name = 'Lights-301'");
                try {
                    $left = $way === 'room off'
                        ? (new DeviceToggleService($states, new SettingsRepository($this->pdo())))->roomOff($this->superAdmin, $room)['kept_on']
                        : array_column($this->service($states)->answerTogether(['zone_id' => $room], 'TURN_OFF', null, null, $this->superAdmin)['left_on'], 'device');
                } finally {
                    $this->pdo()->exec("UPDATE devices SET safety_critical = 0 WHERE name = 'Lights-301'");
                }
                self::assertSame(['ON', 'OFF'], [$this->state('Lights-301'), $this->state('AC-301')], "$way, $moment");
                self::assertSame(['Lights-301'], $left, "$way, $moment");
            }
        }
    }

    public function testAQuestionAnsweredInAnotherWindowIsNotReportedAsStillOn(): void
    {
        $room = $this->room301Asked();
        $first = (string) $this->pdo()->query('SELECT d.name FROM alerts a JOIN devices d ON d.id = a.device_id ORDER BY a.id LIMIT 1')->fetchColumn();
        $other = $first === 'AC-301' ? 'Lights-301' : 'AC-301';
        $states = $this->atTheSwitchOf($first, "UPDATE alerts a JOIN devices d ON d.id = a.device_id
            SET a.action_status = 'TURNED_OFF', d.state = 'OFF' WHERE d.name = '$other'");

        $out = $this->service($states)->answerTogether(['zone_id' => $room], 'TURN_OFF', null, null, $this->superAdmin);

        self::assertSame([1, []], [$out['turned_off'], $out['left_on']]);
        self::assertSame(['OFF', 'OFF'], [$this->state($first), $this->state($other)]);
    }

    public function testMarkingADeviceAfterItsAlertCameStartsTheWaitThen(): void
    {
        $light = $this->onlyTheLightAndTheRack();
        $this->service()->tick($this->at('18:30:00'));
        self::assertNull($this->alerts()[0]['deadline'], 'not marked yet: no switch-off');

        $this->service()->setAutoOff($light, true, $this->superAdmin);
        $this->service()->tick($this->at('19:00:00'));
        self::assertSame($this->at('19:30:00'), $this->alerts()[0]['deadline'], 'the 30-minute wait starts when it was marked');
        self::assertSame('ON', $this->state('Lights-301'));

        $this->service()->tick($this->at('19:30:00'));
        self::assertSame('OFF', $this->state('Lights-301'));
        self::assertSame('AUTO_OFF', $this->alerts()[0]['action_status']);
    }
}
