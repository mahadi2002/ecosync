<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Env;
use App\Repositories\UserRepository;
use App\Services\DemoAccountService;

/** CR-001 (SCRUM-102): the demo account signs in with one button and is an ordinary, limited Operator. */
final class DemoAccountApiTest extends HttpApiTestCase
{
    protected function extraEnv(): string
    {
        return "DEMO_EMAIL=demo@test.local\n";
    }

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM login_attempts');
        $this->addUser('demo@test.local', 'never-used-' . bin2hex(random_bytes(8)));
        $this->startServer();
    }

    public function testTheButtonSignsInAsALimitedOperator(): void
    {
        [, , $body] = $this->call('GET', 'api/auth/demo.php');
        self::assertTrue($body['data']['available']);

        [$status, , $body] = $this->call('POST', 'api/auth/demo.php', null, $this->csrf());
        self::assertSame(200, $status);
        self::assertSame('USER', $body['data']['user']['role']);
        $csrf = $body['data']['csrf_token'];

        [, , $me] = $this->call('GET', 'api/auth/me.php');
        self::assertTrue($me['data']['is_demo']);
        self::assertSame(403, $this->call('GET', 'api/users.php')[0], 'no user management');
        self::assertSame(403, $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf)[0], 'no clock control');
        self::assertSame(403, $this->call('POST', 'api/rules.php', ['name' => 'x'], $csrf)[0], 'no rule changes');
        self::assertSame(403, $this->call('POST', 'api/savings/whatif.php', ['rule_ids' => [1], 'scenario' => 'uiu-weekday.csv'], $csrf)[0],
            'no what-if: it replays the shared simulation (SCRUM-84)');

        $rack = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Server Rack'")->fetchColumn();
        [$status, , $body] = $this->call('POST', "api/devices/toggle.php?id=$rack", ['state' => 'OFF'], $csrf);
        self::assertSame(403, $status, 'the safety rule holds for the demo account');
        self::assertStringContainsString('owner of their Space', $body['error']);
    }

    public function testTheDemoCannotChangeTheFloorOrSwitchRealDevices(): void
    {
        [, , $body] = $this->call('POST', 'api/auth/demo.php', null, $this->csrf());
        $csrf = $body['data']['csrf_token'];
        $zone = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Room 301'")->fetchColumn();
        $device = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'AC-301'")->fetchColumn();
        self::assertSame(403, $this->call('POST', 'api/zones.php', ['name' => 'Spam', 'floor' => '1', 'type' => 'LAB'], $csrf)[0]);
        self::assertSame(403, $this->call('PUT', "api/zones.php?id=$zone", ['name' => 'Renamed', 'floor' => '3', 'type' => 'CLASSROOM'], $csrf)[0]);
        self::assertSame(403, $this->call('POST', 'api/devices.php', ['zone_id' => $zone, 'name' => 'X', 'category' => 'HVAC', 'rated_watt' => 10], $csrf)[0]);
        self::assertSame(403, $this->call('PUT', "api/devices.php?id=$device", ['name' => 'lol'], $csrf)[0]);
        self::assertSame(403, $this->call('PATCH', "api/zones.php?id=$zone", ['action' => 'new_qr'], $csrf)[0]);
        self::assertSame(403, $this->call('GET', 'api/sensor-keys.php')[0]);
        self::assertSame(403, $this->call('POST', 'api/sensor-keys.php', ['device_id' => $device], $csrf)[0]);
        self::assertSame('AC-301', $this->pdo()->query("SELECT name FROM devices WHERE id = $device")->fetchColumn());

        $this->pdo()->exec("UPDATE devices SET driver = 'mqtt', state = 'ON' WHERE id = $device");
        try {
            [$status, , $body] = $this->call('POST', "api/devices/toggle.php?id=$device", ['state' => 'OFF'], $csrf);
            self::assertSame(403, $status);
            self::assertStringContainsString('real devices', $body['error']);
            self::assertSame(403, $this->call('POST', "api/devices/hand-back.php?id=$device", [], $csrf)[0], 'nor give one back (UX-02)');
        } finally {
            $this->pdo()->exec("UPDATE devices SET driver = NULL WHERE id = $device");
        }
        $lights = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'Lights-302'")->fetchColumn();
        $this->pdo()->exec("UPDATE devices SET state = 'ON' WHERE id = $lights");
        self::assertSame(200, $this->call('POST', "api/devices/toggle.php?id=$lights", ['state' => 'OFF'], $csrf)[0], 'simulated devices still switch');
        self::assertSame(200, $this->call('POST', "api/devices/hand-back.php?id=$lights", [], $csrf)[0], 'and are given back (UX-02)');
    }

    public function testTheButtonNeedsTheCsrfToken(): void
    {
        self::assertSame(403, $this->call('POST', 'api/auth/demo.php')[0]);
    }

    public function testANormalOperatorIsNotTheDemo(): void
    {
        $this->addUser('real-op@test.local', 'Real#Pass1');
        $this->logIn('real-op@test.local', 'Real#Pass1');
        [, , $me] = $this->call('GET', 'api/auth/me.php');
        self::assertFalse($me['data']['is_demo']);
    }

    public function testTheNightlyResetPutsTheFloorBackAndKeepsSensorReadings(): void
    {
        $pdo = $this->pdo();
        $file = (string) tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "DEMO_EMAIL=demo@test.local\n");
        Env::load($file);
        unlink($file);
        $demo = new DemoAccountService(new UserRepository($pdo), $pdo);
        $demo->setUp();
        $before = $pdo->query('SELECT id, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);

        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = '2030-01-01 00:00:00' WHERE name = 'AC-301'");
        $zone = (int) $pdo->query("SELECT id FROM zones WHERE name = 'Room 302'")->fetchColumn();
        $pdo->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, 1, 'QR', NOW())")->execute([$zone]);
        $device = (int) $pdo->query("SELECT id FROM devices WHERE name = 'AC-302'")->fetchColumn();
        $pdo->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, 1234, NOW())')->execute([$device]);

        $pdo->exec('DELETE FROM device_state_log');
        $done = $demo->reset();
        self::assertSame(1, $done['devices']);
        self::assertSame($before, $pdo->query('SELECT id, state FROM devices ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR));
        self::assertNull($pdo->query("SELECT override_until FROM devices WHERE name = 'AC-301'")->fetchColumn() ?: null);
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM energy_readings WHERE watts = 1234')->fetchColumn());
        // Logged like any change, with no user; real people's check-ins stay.
        self::assertSame(['MANUAL', null], array_values($pdo->query('SELECT source, user_id FROM device_state_log')->fetch()));
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM occupancy_log WHERE source = 'QR'")->fetchColumn());
    }
}
