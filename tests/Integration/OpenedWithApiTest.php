<?php
declare(strict_types=1);

namespace Tests\Integration;

/** S-9: two pages edit one room or device. The second save is refused, never silently put over the first. */
final class OpenedWithApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Opened#With1';
    private int $zone = 0;
    private int $device = 0;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.name = 'Two tabs home'");
        $pdo->exec("DELETE z FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.name = 'Two tabs home'");
        $pdo->exec("DELETE FROM sites WHERE name = 'Two tabs home'");
        $this->addUser('two-tabs@test.local', self::PASSWORD);
        $pdo->exec("INSERT INTO sites (name, type, created_by) SELECT 'Two tabs home', 'HOME', id FROM users WHERE email = 'two-tabs@test.local'");
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, description, qr_token) VALUES ({$pdo->lastInsertId()}, 'Bedroom', '1', 'HOME_ROOM', '', '" . bin2hex(random_bytes(16)) . "')");
        $this->zone = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ({$this->zone}, 'Bed fan', 'FAN', 75)");
        $this->device = (int) $pdo->lastInsertId();
        $this->startServer();
    }

    public function testTheSecondSaveOfARoomIsRefused(): void
    {
        $csrf = $this->logIn('two-tabs@test.local', self::PASSWORD);
        $url = "api/zones.php?id={$this->zone}";
        $opened = ['name' => 'Bedroom', 'floor' => 1, 'type' => 'HOME_ROOM', 'description' => ''];
        self::assertSame(200, $this->call('PUT', $url, ['description' => 'From tab one', 'opened_with' => $opened] + $opened, $csrf)[0]);

        // Tab two still shows the old description. Its floor is new, and must not be made for a refused save.
        $floors = $this->pdo()->query('SELECT COUNT(*) FROM floors')->fetchColumn();
        [$status, , $body] = $this->call('PUT', $url, ['name' => 'Guest room', 'floor' => 7, 'opened_with' => $opened] + $opened, $csrf);
        self::assertSame(409, $status);
        self::assertStringContainsString('changed on another page', $body['error']);
        self::assertSame(['Bedroom', 'From tab one'], $this->pdo()->query("SELECT name, description FROM zones WHERE id = {$this->zone}")->fetch(\PDO::FETCH_NUM));
        self::assertSame($floors, $this->pdo()->query('SELECT COUNT(*) FROM floors')->fetchColumn());

        $now = ['description' => 'From tab one'] + $opened;
        self::assertSame(200, $this->call('PUT', $url, ['name' => 'Guest room', 'opened_with' => $now] + $now, $csrf)[0], 'after loading the new values');
        self::assertSame(200, $this->call('PUT', $url, $opened, $csrf)[0], 'a client that sends no opened_with works as before');
        self::assertContains($this->call('PUT', $url, ['opened_with' => 'x'] + $opened, $csrf)[0], [400, 422]);
        self::assertContains($this->call('PUT', $url, ['opened_with' => ['name' => []]] + $opened, $csrf)[0], [400, 422]);
    }

    public function testTheSecondSaveOfADeviceIsRefusedButASwitchIsNoEdit(): void
    {
        $csrf = $this->logIn('two-tabs@test.local', self::PASSWORD);
        $url = "api/devices.php?id={$this->device}";
        $opened = ['zone_id' => $this->zone, 'name' => 'Bed fan', 'category' => 'FAN', 'rated_watt' => 75, 'priority' => 'LOW', 'safety_critical' => false];
        $this->pdo()->exec("UPDATE devices SET state = 'OFF', override_until = '2099-01-01 00:00:00' WHERE id = {$this->device}");
        self::assertSame(200, $this->call('PUT', $url, ['safety_critical' => true, 'opened_with' => $opened] + $opened, $csrf)[0], 'its state is not part of the form');

        self::assertSame(409, $this->call('PUT', $url, ['rated_watt' => 80, 'opened_with' => $opened] + $opened, $csrf)[0]);
        self::assertSame([75, 1], array_map('intval', $this->pdo()->query("SELECT rated_watt, safety_critical FROM devices WHERE id = {$this->device}")->fetch(\PDO::FETCH_NUM)));

        $now = ['safety_critical' => true] + $opened;
        self::assertSame(200, $this->call('PUT', $url, ['rated_watt' => 80, 'opened_with' => $now] + $now, $csrf)[0]);
    }
}
