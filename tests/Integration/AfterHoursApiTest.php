<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-122 over HTTP: api/after-hours.php lists the unanswered alerts, Turn off answers with the CSRF
 * token and logs the person, the settings of a place need its creator or the Super Admin, and the
 * alerts list carries the answer.
 */
final class AfterHoursApiTest extends HttpApiTestCase
{
    private const ADMIN = 'admin@after-hours-api.test';
    private const PASSWORD = 'AfterHours@Api2026';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec('DELETE FROM alerts');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('DELETE FROM site_hours');
        $pdo->exec("UPDATE devices SET state = 'ON', override_until = NULL, auto_off_after_hours = 0 WHERE name = 'Lights-301'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 18:30:00', running = 0 WHERE id = 1");
        $this->addUser(self::ADMIN, self::PASSWORD);
        $this->startServer();
    }

    protected function tearDown(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
        $this->pdo()->exec('DELETE FROM site_hours');
        parent::tearDown();
    }

    private function raise(): int
    {
        $id = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lights-301'")->fetchColumn();
        $this->pdo()->prepare(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status)
             VALUES (?, 'AFTER_HOURS', 'INFO', 'Lights-301 is ON outside working hours (18:30)', '2026-12-21 18:30:00', 'PENDING')"
        )->execute([$id]);
        return (int) $this->pdo()->lastInsertId();
    }

    public function testTheUiuAccountSeesTheAlertAndTurnsTheLightOff(): void
    {
        $alert = $this->raise();
        $csrf = $this->logIn(self::ADMIN, self::PASSWORD);
        self::assertSame([], $this->call('GET', 'api/after-hours.php')[2]['data'], 'CR-002: another User does not see a UIU alert');
        self::assertSame(403, $this->call('POST', 'api/after-hours.php', ['alert_id' => $alert, 'action' => 'TURN_OFF'], $csrf)[0], 'nor answers it');

        $this->cookie = '';
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');

        [$status, , $pending] = $this->call('GET', 'api/after-hours.php');
        self::assertSame(200, $status);
        self::assertSame(['Lights-301'], array_column($pending['data'], 'device'));
        self::assertSame('UIU campus', $pending['data'][0]['site']);

        self::assertSame(403, $this->call('POST', 'api/after-hours.php', ['alert_id' => $alert, 'action' => 'TURN_OFF'])[0], 'CSRF');
        self::assertSame(400, $this->call('POST', 'api/after-hours.php', ['alert_id' => 'x', 'action' => 'TURN_OFF'], $csrf)[0]);
        [$status, , $out] = $this->call('POST', 'api/after-hours.php', ['alert_id' => $alert, 'action' => 'TURN_OFF'], $csrf);
        self::assertSame(200, $status);
        self::assertSame('TURNED_OFF', $out['data']['action_status']);
        self::assertSame('OFF', (string) $this->pdo()->query("SELECT state FROM devices WHERE name = 'Lights-301'")->fetchColumn());
        self::assertSame(409, $this->call('POST', 'api/after-hours.php', ['alert_id' => $alert, 'action' => 'TURN_OFF'], $csrf)[0], 'answered already');

        [, , $list] = $this->call('GET', 'api/alerts.php?limit=10');
        self::assertSame(['TURNED_OFF', 'UIU Building'], [$list['data'][0]['action_status'], $list['data'][0]['answered_by']], 'the alerts list names who answered');
        self::assertSame([], $this->call('GET', 'api/after-hours.php')[2]['data'], 'nothing left to answer');
    }

    public function testPlaceSettingsNeedTheOwner(): void
    {
        $csrf = $this->logIn(self::ADMIN, self::PASSWORD);
        self::assertSame(404, $this->call('GET', 'api/after-hours.php?site_id=1')[0], "CR-002: another User's Space is not there");
        $hours = ['work_start' => '08:00', 'work_end' => '16:00', 'work_days' => ['SUN', 'MON'], 'grace_minutes' => 20];
        self::assertSame(403, $this->call('PUT', 'api/after-hours.php?site_id=1', $hours, $csrf)[0]);
        $lights = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lights-301'")->fetchColumn();
        self::assertSame(403, $this->call('PUT', "api/after-hours.php?device_id=$lights", ['auto_off' => true], $csrf)[0]);

        $this->cookie = '';
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status, , $pilot] = $this->call('GET', 'api/after-hours.php?site_id=1');
        self::assertSame([200, true], [$status, $pilot['data']['can_manage']]);
        self::assertContains('Server Rack', array_column($pilot['data']['devices'], 'name'));
        [$status, , $saved] = $this->call('PUT', 'api/after-hours.php?site_id=1', $hours, $csrf);
        self::assertSame(200, $status);
        self::assertSame([true, ['MON', 'SUN'], 20], [$saved['data']['own_hours'], $saved['data']['work_days'], $saved['data']['grace_minutes']]);
        [$status, , $marked] = $this->call('PUT', "api/after-hours.php?device_id=$lights", ['auto_off' => true], $csrf);
        self::assertSame([200, true], [$status, $marked['data']['auto_off']]);
        self::assertSame(400, $this->call('PUT', "api/after-hours.php?device_id=$lights", ['auto_off' => 'yes'], $csrf)[0]);
        $this->pdo()->exec("UPDATE devices SET auto_off_after_hours = 0 WHERE id = $lights");
    }
}
