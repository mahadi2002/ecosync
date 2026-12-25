<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\OccupancyService;

/** A place that leaves its rooms to its caretakers: only the owner and a phone with their code update a room by QR code. */
final class CaretakerCheckInApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'CheckIn#Pass1';
    private const CODE = '730518';
    private int $site = 0;
    private int $zone = 0;
    private string $token = '';
    /** @var array<string, int> */
    private array $devices = [];
    private string $pass = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec("DELETE d FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.name = 'Test mosque'");
        $pdo->exec("DELETE z FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.name = 'Test mosque'");
        $pdo->exec("DELETE FROM sites WHERE name = 'Test mosque'");
        foreach (['owner', 'other'] as $who) {
            $this->addUser("mosque-$who@test.local", self::PASSWORD);
        }
        $pdo->exec("INSERT INTO sites (name, type, type_label, created_by) SELECT 'Test mosque', 'OTHER', 'Mosque', id FROM users WHERE email = 'mosque-owner@test.local'");
        $this->site = (int) $pdo->lastInsertId();
        $this->token = bin2hex(random_bytes(16));
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ({$this->site}, 'Prayer hall', '1', 'HOME_ROOM', '{$this->token}')");
        $this->zone = (int) $pdo->lastInsertId();
        foreach (['Lamp' => ['LIGHTING', 0], 'Fan' => ['FAN', 0], 'AC' => ['HVAC', 0], 'Fridge' => ['REFRIGERATION', 0], 'Exit light' => ['LIGHTING', 1]] as $name => [$category, $critical]) {
            $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state, safety_critical) VALUES ({$this->zone}, '$name', '$category', 50, 'ON', $critical)");
            $this->devices[$name] = (int) $pdo->lastInsertId();
        }
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 10:00:00'");
        $this->startServer();
    }

    private function setCode(?string $code): int
    {
        $this->cookie = '';
        $csrf = $this->logIn('mosque-owner@test.local', self::PASSWORD);
        $status = $this->call('PATCH', 'api/plan.php', ['site_id' => $this->site, 'caretaker_code' => $code], $csrf)[0];
        $this->cookie = '';
        return $status;
    }

    /** @return array{int, array<string, mixed>} */
    private function post(array $body): array
    {
        $csrf = $this->csrf();
        $session = $this->cookie;
        $this->cookie .= $this->pass;
        [$status, , $json] = $this->call('POST', 'api/occupancy.php', ['token' => $this->token] + $body, $csrf);
        $this->cookie = $session;
        return [$status, $json];
    }

    private function looks(string $pass = ''): ?string
    {
        $session = $this->cookie;
        $this->cookie .= $pass;
        $data = $this->call('GET', "api/occupancy.php?token={$this->token}")[2]['data'];
        $this->cookie = $session;
        return $data['caretaker'];
    }

    /** Enters the right code and keeps the pass, as the phone does. */
    private function enter(): void
    {
        $csrf = $this->csrf();
        [$status, $headers] = $this->call('POST', 'api/occupancy.php', ['token' => $this->token, 'code' => self::CODE], $csrf);
        self::assertSame(200, $status);
        $all = is_array($headers) ? implode("\n", array_map(static fn (mixed $h): string => is_array($h) ? implode("\n", $h) : (string) $h, $headers)) : (string) $headers;
        self::assertSame(1, preg_match('/(ecosync_caretaker_[0-9a-f]{16}=[0-9a-f]{64});.*HttpOnly/i', $all, $m), $all);
        $this->pass = '; ' . $m[1];
    }

    /** @return array<string, string> */
    private function states(): array
    {
        return $this->pdo()->query("SELECT name, state FROM devices WHERE zone_id = {$this->zone} ORDER BY id")->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function testWithoutACodeEverybodyChecksInAsBefore(): void
    {
        self::assertNull($this->looks());
        self::assertSame(200, $this->post(['occupied' => true])[0]);
        [$status, $body] = $this->post(['occupied' => false]);
        self::assertSame([200, 0], [$status, $body['data']['switched_off']]);
        self::assertNotContains('OFF', $this->states(), 'a visitor who leaves switches nothing off');
        self::assertSame(400, $this->post(['code' => self::CODE])[0], 'no code to enter here');
    }

    public function testOnlyACaretakerUpdatesTheRoom(): void
    {
        self::assertSame(200, $this->setCode(self::CODE));
        self::assertSame('ASK', $this->looks());
        foreach ([true, false] as $occupied) {
            [$status, $body] = $this->post(['occupied' => $occupied]);
            self::assertSame([403, OccupancyService::CARETAKERS_ONLY], [$status, $body['error']]);
        }
        self::assertSame(400, $this->post(['code' => '999111'])[0]);
        self::assertSame(400, $this->post(['code' => 730518])[0], 'text only');
        self::assertSame(400, $this->post(['code' => null])[0]);

        $this->enter();
        $this->cookie = ''; // another day: the session is gone, the pass is not
        self::assertSame('YES', $this->looks($this->pass));
        self::assertSame(200, $this->post(['occupied' => true])[0]);
        [$status, $body] = $this->post(['occupied' => false]);
        self::assertSame([200, false, 3], [$status, $body['data']['zone']['occupied'], $body['data']['switched_off']]);
        self::assertSame(['Lamp' => 'OFF', 'Fan' => 'OFF', 'AC' => 'OFF', 'Fridge' => 'ON', 'Exit light' => 'ON'], $this->states());
        $log = $this->pdo()->query("SELECT source, user_id, reason FROM device_state_log WHERE device_id = {$this->devices['Lamp']} ORDER BY id DESC LIMIT 1")->fetch();
        self::assertSame(['MANUAL', null, 'a caretaker said everyone has left'], [$log['source'], $log['user_id'], $log['reason']]);

        // The room opens again: the rules and schedules need not wait for the manual hour.
        $held = fn (): int => (int) $this->pdo()->query("SELECT COUNT(*) FROM devices WHERE zone_id = {$this->zone} AND override_until IS NOT NULL")->fetchColumn();
        self::assertSame(3, $held());
        self::assertSame(200, $this->post(['occupied' => true])[0]);
        self::assertSame(0, $held());
    }

    public function testANewCodeEndsTheOldPassesAndAnotherPlaceDoesNotTakeThem(): void
    {
        $this->setCode(self::CODE);
        $this->enter();
        $this->setCode('418205');
        self::assertSame('ASK', $this->looks($this->pass));
        self::assertSame(403, $this->post(['occupied' => false])[0]);
        $name = strtok(substr($this->pass, 2), '=');
        self::assertSame('ASK', $this->looks("; $name=" . str_repeat('0', 64)), 'a made-up pass');
        $this->setCode(self::CODE);
        self::assertSame('ASK', $this->looks($this->pass), 'the same digits again are a new code');
        $this->setCode(null);
        self::assertNull($this->looks());
    }

    public function testCodesCannotBeTriedForLong(): void
    {
        $this->setCode(self::CODE);
        $this->enter();
        $this->cookie = '';
        $keep = $this->pass;
        $this->pass = '';
        for ($i = 0; $i < 10; $i++) {
            self::assertSame(400, $this->post(['code' => sprintf('11%04d', $i)])[0]);
        }
        self::assertSame(429, $this->post(['code' => self::CODE])[0], 'even the right one waits');
        $this->pass = $keep;
        self::assertSame(200, $this->post(['occupied' => true])[0], 'a phone that has the pass goes on');
    }

    public function testOnlyTheOwnerSetsTheCodeAndItIsNeverShown(): void
    {
        foreach (['12345', '1234567', 'abcdef', '123456', '111111', '121212', ''] as $bad) {
            self::assertSame(400, $this->setCode($bad), $bad);
        }
        $csrf = $this->logIn('mosque-other@test.local', self::PASSWORD);
        self::assertSame(404, $this->call('PATCH', 'api/plan.php', ['site_id' => $this->site, 'caretaker_code' => self::CODE], $csrf)[0]);
        self::assertSame(200, $this->setCode(self::CODE));
        self::assertNotSame(self::CODE, $this->pdo()->query("SELECT caretaker_code FROM sites WHERE id = {$this->site}")->fetchColumn());

        $this->logIn('mosque-owner@test.local', self::PASSWORD);
        self::assertSame('YES', $this->looks(), 'the owner needs no code');
        $answers = json_encode([$this->call('GET', 'api/plan.php')[2], $this->call('GET', 'api/zones.php')[2], $this->call('GET', "api/occupancy.php?token={$this->token}")[2]]);
        self::assertStringNotContainsString('$2y$', (string) $answers);
        self::assertStringNotContainsString('caretaker_code', (string) $answers);
    }
}
