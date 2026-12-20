<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-121 over HTTP: api/schedules.php lists for anyone logged in, saves and deletes for the
 * Super Admin (on the UIU pilot site), refuses another admin with 403, needs the CSRF token, and
 * a tick then switches the scheduled device.
 */
final class SchedulesApiTest extends HttpApiTestCase
{
    private const ADMIN = 'admin@schedules-api.test';
    private const PASSWORD = 'Schedules@Api2026';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec('DELETE FROM device_schedules');
        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = NULL WHERE name = 'Projector-301'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:00:00', running = 0 WHERE id = 1");
        $this->addAdmin(self::ADMIN, self::PASSWORD);
        $this->startServer();
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec('DELETE FROM device_schedules');
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
        parent::tearDown();
    }

    private function projector(): int
    {
        return (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Projector-301'")->fetchColumn();
    }

    public function testSuperAdminSchedulesADeviceAndTheTickSwitchesIt(): void
    {
        $id = $this->projector();
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        $body = ['days' => ['MON', 'TUE', 'WED', 'THU', 'FRI'], 'on_at' => '08:10', 'off_at' => '09:00'];

        self::assertSame(403, $this->call('PUT', "api/schedules.php?device_id=$id", $body)[0], 'CSRF on every write');
        [$status, , $saved] = $this->call('PUT', "api/schedules.php?device_id=$id", $body, $csrf);
        self::assertSame(200, $status);
        self::assertSame(['Projector-301', '08:10', '09:00', true], [$saved['data']['device'], $saved['data']['on_at'], $saved['data']['off_at'], $saved['data']['enabled']]);

        [$status, , $list] = $this->call('GET', 'api/schedules.php');
        self::assertSame(200, $status);
        self::assertSame(['Projector-301'], array_column($list['data']['schedules'], 'device'));
        self::assertContains(1, $list['data']['can_manage_sites']);
        self::assertSame('2026-12-21', $list['data']['sun']['date']);

        [$status, , $step] = $this->call('POST', 'api/simulation/control.php', ['action' => 'step', 'minutes' => 15], $csrf);
        self::assertSame(200, $status, 'step to 08:15');
        self::assertSame('ON', (string) $this->pdo()->query("SELECT state FROM devices WHERE id = $id")->fetchColumn());
        self::assertContains('Schedule', array_column($step['data']['rule_decisions'], 'rule'));

        [, , $feed] = $this->call('GET', 'api/activity.php');
        self::assertSame('Schedule changed Projector-301: OFF to ON', $feed['data']['items'][0]['text']);

        [$status] = $this->call('DELETE', "api/schedules.php?id={$saved['data']['id']}", null, $csrf);
        self::assertSame(200, $status);
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM device_schedules')->fetchColumn());
    }

    public function testAnotherAdminSeesButCannotChangePilotSchedules(): void
    {
        $id = $this->projector();
        $csrf = $this->logIn(self::ADMIN, self::PASSWORD);
        [$status, , $list] = $this->call('GET', 'api/schedules.php');
        self::assertSame(200, $status);
        self::assertSame([], $list['data']['can_manage_sites']);

        [$status, , $refused] = $this->call('PUT', "api/schedules.php?device_id=$id", ['days' => ['MON'], 'on_at' => '18:00', 'off_at' => '23:00'], $csrf);
        self::assertSame(403, $status);
        self::assertStringContainsString('Only the Super Admin', (string) $refused['error']);
        self::assertSame(400, $this->call('GET', 'api/schedules.php?device_id=abc')[0]);
        self::assertSame(405, $this->call('POST', 'api/schedules.php', [], $csrf)[0]);
    }
}
