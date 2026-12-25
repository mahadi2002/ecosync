<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\ComfortRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\ScheduleRepository;

/** UX-02: a device switched by hand can be given back to the rules before its hour is over. */
final class HandBackApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Hand@Back2026';
    private const OWNER = 'uiu@ecosync.local';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec('UPDATE devices SET override_until = NULL');
        $this->addUser('stranger@back.test', self::PASSWORD);
        $this->addUser('manager@back.test', self::PASSWORD);
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'manager@back.test'");
        $this->startServer();
    }

    private function as(string $email, string $password = self::PASSWORD): string
    {
        $this->cookie = '';
        return $this->logIn($email, $password);
    }

    private function device(string $name): int
    {
        $stmt = $this->pdo()->prepare('SELECT id FROM devices WHERE name = ?');
        $stmt->execute([$name]);
        return (int) $stmt->fetchColumn();
    }

    private function heldUntil(int $id): ?string
    {
        $value = $this->pdo()->query("SELECT override_until FROM devices WHERE id = $id")->fetchColumn();
        return $value === null ? null : (string) $value;
    }

    public function testTheOwnerGivesADeviceBackAndTheListSaysSo(): void
    {
        $id = $this->device('AC-302');
        $csrf = $this->as(self::OWNER, 'EcoSync@2026');
        $state = $this->call('GET', 'api/devices.php')[2]['data'];
        $was = array_column($state, 'state', 'id')[$id];
        $now = $was === 'ON' ? 'OFF' : 'ON';
        self::assertSame(200, $this->call('POST', "api/devices/toggle.php?id=$id", ['state' => $now], $csrf)[0]);
        self::assertNotNull($this->heldUntil($id));

        [$status, , $answer] = $this->call('POST', "api/devices/hand-back.php?id=$id", [], $csrf);
        self::assertSame([200, null, $now], [$status, $answer['data']['override_until'], $answer['data']['state']]);
        self::assertNull($this->heldUntil($id));

        $feed = $this->call('GET', 'api/activity.php?limit=5')[2]['data']['items'];
        self::assertSame('hand_back', $feed[0]['kind']);
        self::assertStringEndsWith('gave AC-302 back to the rules', $feed[0]['text']);

        self::assertSame(200, $this->call('POST', "api/devices/hand-back.php?id=$id", [], $csrf)[0], 'a double click is harmless');
        self::assertSame(2, (int) $this->pdo()->query("SELECT COUNT(*) FROM device_state_log WHERE device_id = $id")->fetchColumn(), 'and is logged once');
    }

    public function testOnlyTheOwnerWithATokenAndNeverASafetyCriticalDevice(): void
    {
        $id = $this->device('AC-302');
        $rack = $this->device('Server Rack');
        $this->pdo()->exec("UPDATE devices SET override_until = '2099-01-01 00:00:00' WHERE id IN ($id, $rack)");
        $url = "api/devices/hand-back.php?id=$id";

        self::assertSame(401, $this->call('POST', $url)[0], 'signed out');
        $csrf = $this->as('stranger@back.test');
        self::assertSame(404, $this->call('POST', $url, [], $csrf)[0], 'another User: the device does not exist for them');
        $csrf = $this->as('manager@back.test');
        self::assertSame(403, $this->call('POST', $url, [], $csrf)[0], 'an Admin');
        $csrf = $this->as('superadmin@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->call('POST', $url, [], $csrf)[0], 'the Super Admin');

        $csrf = $this->as(self::OWNER, 'EcoSync@2026');
        self::assertSame(403, $this->call('POST', $url, [])[0], 'CSRF');
        self::assertSame(405, $this->call('GET', $url)[0]);
        self::assertSame(404, $this->call('POST', 'api/devices/hand-back.php?id=999999', [], $csrf)[0]);
        [$status, , $refused] = $this->call('POST', "api/devices/hand-back.php?id=$rack", [], $csrf);
        self::assertSame(409, $status);
        self::assertStringContainsString('safety-critical', $refused['error']);

        self::assertNotNull($this->heldUntil($id), 'nobody above changed it');
        self::assertNotNull($this->heldUntil($rack));
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM device_state_log')->fetchColumn());
    }

    /** The rules ask the log who changed a device last; giving it back is not a change of the device. */
    public function testTheRowDoesNotHideWhatARuleDidBefore(): void
    {
        $pdo = $this->pdo();
        $id = $this->device('AC-302');
        $user = (int) $pdo->query("SELECT id FROM users WHERE email = '" . self::OWNER . "'")->fetchColumn();
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time) VALUES
            ($id, 'ON', 'ON', 'RULE', '2026-12-21 09:00:00'), ($id, 'OFF', 'ON', 'COMFORT', '2026-12-21 10:00:00')");
        $pdo->exec("UPDATE devices SET override_until = '2099-01-01 00:00:00' WHERE id = $id"); // a "Keep on"
        self::assertTrue((new \App\Repositories\DeviceStateRepository($pdo))->endOverride($id, $user));

        self::assertSame('RULE', (new RuleEngineRepository($pdo))->lastSetpointSource($id));
        self::assertSame('2026-12-21 10:00:00', (new ScheduleRepository($pdo))->lastChangeAt($id));
        $comfort = array_column((new ComfortRepository($pdo))->devices(), 'last_source', 'id');
        self::assertSame('COMFORT', $comfort[$id]);
    }
}
