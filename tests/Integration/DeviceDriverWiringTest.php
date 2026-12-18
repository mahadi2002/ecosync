<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Devices\DeviceDrivers;
use App\Devices\MqttDriver;
use App\Models\User;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\SettingsRepository;
use App\Services\DeviceToggleService;
use App\Simulation\RuleEngine;
use DateTimeImmutable;
use Tests\Support\FakePublisher;

/** SCRUM-93: after a successful state change the device's driver is called; a failure never undoes the change. */
final class DeviceDriverWiringTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET driver = NULL, override_until = NULL");
        $pdo->exec("UPDATE devices SET state = 'ON' WHERE name IN ('Lights-301', 'Server Rack')");
        foreach (['device_state_log', 'occupancy_log', 'alerts', 'external_cache'] as $t) {
            $pdo->exec("DELETE FROM $t");
        }
        $pdo->exec('UPDATE rules SET enabled = 1');
        $pdo->exec("UPDATE sim_state SET sim_time = '" . self::DAY . " 10:00:00' WHERE id = 1");
        // Zone 1 (and so Lights-301) has been empty since 08:00.
        $pdo->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (1, 0, 'SCENARIO', '" . self::DAY . " 08:00:00')");
    }

    private function id(string $name): int
    {
        $s = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $s->execute([$name]);
        return (int) $s->fetchColumn();
    }

    private function state(string $name): string
    {
        $s = $this->pdo()->prepare('SELECT state FROM devices WHERE name = ?');
        $s->execute([$name]);
        return (string) $s->fetchColumn();
    }

    private function useMqtt(string $name): int
    {
        $this->pdo()->prepare("UPDATE devices SET driver = 'mqtt' WHERE name = ?")->execute([$name]);
        return $this->id($name);
    }

    private function states(FakePublisher $publisher): DeviceStateRepository
    {
        return new DeviceStateRepository($this->pdo(), DeviceDrivers::listener($this->pdo(), $publisher));
    }

    private function runRules(DeviceStateRepository $states): void
    {
        (new RuleEngine(new RuleEngineRepository($this->pdo()), $states, new DashboardRepository($this->pdo())))
            ->run(new DateTimeImmutable(self::DAY . ' 11:00:01'));
    }

    private function admin(): User
    {
        return new User(1, 'Super', 'superadmin@ecosync.local', 'x', User::SUPER_ADMIN, User::ACTIVE, '2026-01-01 00:00:00');
    }

    /** @return list<array<string, mixed>> */
    private function unreachableAlerts(): array
    {
        return $this->pdo()->query("SELECT * FROM alerts WHERE type = 'DEVICE_UNREACHABLE'")->fetchAll();
    }

    public function testADeviceWithoutADriverPublishesNothing(): void
    {
        $publisher = new FakePublisher();
        $this->runRules($this->states($publisher));
        self::assertSame('OFF', $this->state('Lights-301'));
        (new DeviceToggleService($this->states($publisher), new SettingsRepository($this->pdo())))
            ->toggle($this->admin(), $this->id('Lights-301'), 'ON');
        self::assertSame('ON', $this->state('Lights-301'));
        self::assertSame([], $publisher->calls);
        self::assertSame([], $this->unreachableAlerts());
    }

    public function testARuleThatSwitchesAnMqttDeviceOffPublishesOnce(): void
    {
        $id = $this->useMqtt('Lights-301');
        $publisher = new FakePublisher();
        $this->runRules($this->states($publisher));
        self::assertSame('OFF', $this->state('Lights-301'));
        self::assertSame([["cmnd/ecosync-$id/POWER", 'OFF']], $publisher->calls);
    }

    public function testAManualToggleOnPublishesOn(): void
    {
        $id = $this->useMqtt('Lights-301');
        $this->pdo()->exec("UPDATE devices SET state = 'OFF' WHERE id = $id");
        $publisher = new FakePublisher();
        (new DeviceToggleService($this->states($publisher), new SettingsRepository($this->pdo())))
            ->toggle($this->admin(), $id, 'ON');
        self::assertSame([["cmnd/ecosync-$id/POWER", 'ON']], $publisher->calls);
    }

    public function testAnUnchangedToggleAndAConflictPublishNothing(): void
    {
        $id = $this->useMqtt('Lights-301');
        $publisher = new FakePublisher();
        (new DeviceToggleService($this->states($publisher), new SettingsRepository($this->pdo())))
            ->toggle($this->admin(), $id, 'ON'); // already ON
        self::assertSame([], $publisher->calls);
    }

    public function testAFailedPublishKeepsTheStateAndRaisesOneAlertPerDay(): void
    {
        $id = $this->useMqtt('Lights-301');
        $publisher = new FakePublisher(false);
        $this->runRules($this->states($publisher));
        self::assertSame('OFF', $this->state('Lights-301'), 'the database keeps the new state');
        $alerts = $this->unreachableAlerts();
        self::assertCount(1, $alerts);
        self::assertSame($id, (int) $alerts[0]['device_id']);
        self::assertSame('WARNING', $alerts[0]['severity']);

        // A second failure on the same day, even after the first alert was read, adds nothing.
        $this->pdo()->exec('UPDATE alerts SET is_read = 1');
        $toggle = new DeviceToggleService($this->states($publisher), new SettingsRepository($this->pdo()));
        $toggle->toggle($this->admin(), $id, 'ON');
        self::assertSame('ON', $this->state('Lights-301'));
        self::assertCount(2, $publisher->calls);
        self::assertCount(1, $this->unreachableAlerts());
    }

    public function testASafetyCriticalDeviceNeverGetsAnOffPublish(): void
    {
        $id = $this->useMqtt('Server Rack');
        $publisher = new FakePublisher();
        // Even the Super Admin switching it off by hand: the plug stays on (defence in depth).
        (new DeviceToggleService($this->states($publisher), new SettingsRepository($this->pdo())))
            ->toggle($this->admin(), $id, 'OFF');
        self::assertSame('OFF', $this->state('Server Rack'), 'the database change is the Super Admin\'s call');
        self::assertSame([], $publisher->calls);
        $alerts = $this->unreachableAlerts();
        self::assertCount(1, $alerts);
        self::assertSame(
            'Server Rack was left ON at the plug: EcoSync never cuts power to a safety-critical device over MQTT. Switch it off at the device.',
            $alerts[0]['message']
        );
        self::assertInstanceOf(MqttDriver::class, DeviceDrivers::resolver($this->pdo(), $publisher)->for('mqtt'));
    }

    public function testTheCurrentStateIsSentNotTheStateThatWasReported(): void
    {
        $id = $this->useMqtt('Lights-301'); // the database says ON
        $publisher = new FakePublisher();
        DeviceDrivers::listener($this->pdo(), $publisher)->stateChanged($id, 'OFF'); // a late, stale OFF
        self::assertSame([["cmnd/ecosync-$id/POWER", 'ON']], $publisher->calls);
    }

    public function testAfterOneFailureTheRestOfTheRequestSkipsPublishingButStillAlerts(): void
    {
        $ids = [$this->useMqtt('Lights-301'), $this->useMqtt('AC-301'), $this->useMqtt('AC-Lab4')];
        $publisher = new FakePublisher(false);
        $listener = DeviceDrivers::listener($this->pdo(), $publisher);
        foreach ($ids as $id) {
            $listener->stateChanged($id, 'ON');
        }
        self::assertCount(1, $publisher->calls);
        self::assertCount(3, $this->unreachableAlerts());
        foreach ($ids as $id) {
            $listener->stateChanged($id, 'ON'); // same day: no new alerts
        }
        self::assertCount(3, $this->unreachableAlerts());
    }

    public function testADatabaseErrorIsLoggedNotAlertedAndNeverThrown(): void
    {
        $id = $this->useMqtt('Lights-301');
        $this->pdo()->exec('ALTER TABLE devices CHANGE driver driver_old ENUM(\'mqtt\') NULL');
        $publisher = new FakePublisher();
        $log = sys_get_temp_dir() . '/ecosync-errlog-' . bin2hex(random_bytes(4));
        $previous = ini_set('error_log', $log);
        try {
            DeviceDrivers::listener($this->pdo(), $publisher)->stateChanged($id, 'ON');
        } finally {
            $this->pdo()->exec('ALTER TABLE devices CHANGE driver_old driver ENUM(\'mqtt\') NULL');
            ini_set('error_log', (string) $previous);
        }
        self::assertSame([], $publisher->calls);
        self::assertSame([], $this->unreachableAlerts());
        self::assertStringContainsString('EcoSync', (string) file_get_contents($log));
        unlink($log);
    }
}
