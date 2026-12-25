<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SEC-02: the owner of a place replaces a room's QR code; the old code stops working at once. */
final class QrCodeApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'QrCode#Pass1';
    private int $zone = 0;
    private string $token = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        foreach (['owner', 'other', 'admin'] as $who) {
            $pdo->exec("DELETE z FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.name = 'QR home'");
            $pdo->exec("DELETE FROM sites WHERE name = 'QR home'");
            $this->addUser("qr-$who@test.local", self::PASSWORD);
        }
        $pdo->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'qr-admin@test.local'");
        $pdo->exec("INSERT INTO sites (name, type, created_by) SELECT 'QR home', 'HOME', id FROM users WHERE email = 'qr-owner@test.local'");
        $this->token = bin2hex(random_bytes(16));
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ({$pdo->lastInsertId()}, 'Bedroom', '1', 'HOME_ROOM', '{$this->token}')");
        $this->zone = (int) $pdo->lastInsertId();
        $this->startServer();
    }

    private function stored(): string
    {
        return (string) $this->pdo()->query("SELECT qr_token FROM zones WHERE id = {$this->zone}")->fetchColumn();
    }

    public function testTheOwnerGetsANewCodeAndTheOldOneStopsWorking(): void
    {
        self::assertSame(200, $this->call('GET', "api/occupancy.php?token={$this->token}")[0]);
        $csrf = $this->logIn('qr-owner@test.local', self::PASSWORD);
        [$status, , $body] = $this->call('PATCH', "api/zones.php?id={$this->zone}", ['action' => 'new_qr'], $csrf);
        self::assertSame(200, $status);
        $new = $body['data']['qr_token'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $new);
        self::assertNotSame($this->token, $new);
        self::assertSame($new, $this->stored());

        $this->cookie = ''; // a phone at the door, no login
        self::assertSame(404, $this->call('GET', "api/occupancy.php?token={$this->token}")[0]);
        self::assertSame(404, $this->call('POST', 'api/occupancy.php', ['token' => $this->token, 'occupied' => true], $this->csrf())[0]);
        self::assertSame('Bedroom', $this->call('GET', "api/occupancy.php?token=$new")[2]['data']['zone']['name']);
    }

    public function testNobodyElseCanReplaceIt(): void
    {
        self::assertSame(401, $this->call('PATCH', "api/zones.php?id={$this->zone}", ['action' => 'new_qr'], $this->csrf())[0], 'a guest');
        foreach (['qr-other@test.local' => 404, 'qr-admin@test.local' => 403] as $email => $status) {
            $this->cookie = '';
            $csrf = $this->logIn($email, self::PASSWORD);
            self::assertSame($status, $this->call('PATCH', "api/zones.php?id={$this->zone}", ['action' => 'new_qr'], $csrf)[0], $email);
        }
        $this->cookie = '';
        $csrf = $this->logIn('qr-owner@test.local', self::PASSWORD);
        self::assertSame(403, $this->call('PATCH', "api/zones.php?id={$this->zone}", ['action' => 'new_qr'], 'wrong')[0], 'CSRF');
        self::assertSame(400, $this->call('PATCH', "api/zones.php?id={$this->zone}", ['action' => 'other'], $csrf)[0]);
        self::assertSame(404, $this->call('PATCH', 'api/zones.php?id=999999', ['action' => 'new_qr'], $csrf)[0]);
        self::assertSame($this->token, $this->stored());
    }
}
