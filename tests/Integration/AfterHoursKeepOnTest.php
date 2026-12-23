<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Models\User;
use App\Repositories\AfterHoursRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Services\AfterHoursService;
use App\Services\DeviceStateMachine;
use App\Services\DeviceToggleService;
use PDO;

/**
 * SCRUM-122 review fix: a Keep on answer is never overruled by a second open alert for the same
 * device, and only one after-hours pass runs at a time, so two dashboards ticking together do not
 * raise two alerts for one device.
 */
final class AfterHoursKeepOnTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21'; // a Monday
    /** @var list<array<string, mixed>>|null */
    private static ?array $seedDevices = null;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until, auto_off_after_hours FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ?, auto_off_after_hours = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['auto_off_after_hours'], $row['id']]);
        }
        $pdo->exec('DELETE FROM site_hours');
        $pdo->exec('DELETE FROM alerts');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec("UPDATE settings SET setting_value = '30' WHERE setting_key = 'after_hours_grace_minutes'");
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE safety_critical = 0");
        $pdo->exec("UPDATE devices SET state = 'ON', auto_off_after_hours = 1 WHERE name = 'Lights-301'");
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 18:30:00', running = 0 WHERE id = 1");
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 00:00:00', running = 0 WHERE id = 1");
    }

    private function service(?PDO $pdo = null): AfterHoursService
    {
        $pdo ??= $this->pdo();
        $states = new DeviceStateRepository($pdo);
        $settings = new SettingsRepository($pdo);
        return new AfterHoursService(
            new AfterHoursRepository($pdo),
            $settings,
            $states,
            new DeviceToggleService($states, $settings),
            new SimulationRepository($pdo),
            new SiteRepository($pdo),
            new DeviceStateMachine(static function (string $line): void {
            }),
        );
    }

    private function time(string $clock): string
    {
        return self::DAY . ' ' . $clock;
    }

    private function lightId(): int
    {
        return (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lights-301'")->fetchColumn();
    }

    private function lightState(): string
    {
        return (string) $this->pdo()->query("SELECT state FROM devices WHERE name = 'Lights-301'")->fetchColumn();
    }

    /** @return list<string> action_status of the light's after-hours alerts, oldest first */
    private function statuses(): array
    {
        return $this->pdo()->query(
            "SELECT a.action_status FROM alerts a JOIN devices d ON d.id = a.device_id
             WHERE a.type = 'AFTER_HOURS' AND d.name = 'Lights-301' ORDER BY a.id"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function testKeepOnWinsOverASecondOpenAlertForTheSameDevice(): void
    {
        $repo = new AfterHoursRepository($this->pdo());
        $light = $this->lightId();
        // Two dashboards raised an alert each before the lock existed (or by any other route).
        $repo->insertPending($light, 'Lights-301 is ON outside working hours (18:30)', $this->time('18:30:00'), $this->time('19:00:00'));
        $repo->insertPending($light, 'Lights-301 is ON outside working hours (18:30)', $this->time('18:30:00'), $this->time('19:00:00'));
        $first = (int) $this->pdo()->query("SELECT MIN(id) FROM alerts WHERE type = 'AFTER_HOURS'")->fetchColumn();
        $superAdmin = new User(2, 'UIU Building', 'uiu@ecosync.local', 'x', User::USER, User::ACTIVE, '2026-12-17 00:00:00'); // CR-002: the UIU account runs the UIU Space

        $this->service()->answer($first, 'KEEP_ON', '21:00', $superAdmin);
        $result = $this->service()->tick($this->time('19:15:00')); // past the other alert's deadline

        self::assertSame('ON', $this->lightState(), 'kept on until 21:00, so the other alert must not switch it off');
        self::assertSame(0, $result['switched_off']);
        self::assertSame(['KEPT_ON', 'RESOLVED'], $this->statuses());
    }

    public function testASecondOpenAlertIsClosedSoOnlyOneWaits(): void
    {
        $repo = new AfterHoursRepository($this->pdo());
        $light = $this->lightId();
        $repo->insertPending($light, 'first', $this->time('18:30:00'), $this->time('19:00:00'));
        $repo->insertPending($light, 'second', $this->time('18:30:00'), $this->time('19:00:00'));

        $result = $this->service()->tick($this->time('18:45:00'));

        self::assertSame(['PENDING', 'RESOLVED'], $this->statuses());
        self::assertSame(1, $result['resolved']);
        self::assertSame(0, $result['raised']);
    }

    public function testATickWaitingForTheLockDoesNothing(): void
    {
        $other = $this->pdo(); // the test connection holds the lock, as another dashboard's tick would
        self::assertSame(1, (int) $other->query("SELECT GET_LOCK(CONCAT('ecosync_after_hours_', MD5(DATABASE())), 0)")->fetchColumn());
        try {
            $second = new PDO(
                sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('TEST_DB_HOST') ?: '127.0.0.1', getenv('TEST_DB_PORT') ?: '3306', getenv('TEST_DB_NAME') ?: 'ecosync_test'),
                getenv('TEST_DB_USER') ?: 'root',
                getenv('TEST_DB_PASS') ?: '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
            $result = $this->service($second)->tick($this->time('18:30:00'));
            self::assertSame(['raised' => 0, 'switched_off' => 0, 'resolved' => 0], $result);
            self::assertSame([], $this->statuses(), 'no alert raised while the other pass runs');
        } finally {
            $other->query("SELECT RELEASE_LOCK(CONCAT('ecosync_after_hours_', MD5(DATABASE())))");
        }

        self::assertSame(1, $this->service()->tick($this->time('18:30:00'))['raised'], 'once the lock is free, the pass runs');
    }
}
