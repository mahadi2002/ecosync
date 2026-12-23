<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-001 (SCRUM-99): POST api/readings.php with a sensor key, and the owners' key management (J-3). */
final class ReadingsApiTest extends HttpApiTestCase
{
    private string $deviceKey = '';
    private string $zoneKey = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['sensor_keys', 'energy_readings', 'login_attempts'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("DELETE FROM occupancy_log WHERE source = 'SENSOR'");
        $pdo->exec('UPDATE devices SET sensor_seen_at = NULL');
        $pdo->exec('UPDATE zones SET sensor_seen_at = NULL');
        $this->startServer();
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [$status, , $body] = $this->call('POST', 'api/sensor-keys.php', ['device' => 'AC-301'], $csrf);
        self::assertSame(201, $status);
        $this->deviceKey = $body['data']['key'];
        [, , $body] = $this->call('POST', 'api/sensor-keys.php', ['zone' => 'Room 301'], $csrf);
        $this->zoneKey = $body['data']['key'];
        $this->cookie = ''; // sensors have no session
    }

    /** @return array{int, string, array<string, mixed>} */
    private function post(mixed $body, string $key): array
    {
        return $this->call('POST', 'api/readings.php', $body, '', $key === '' ? [] : ['Authorization' => "Bearer $key"]);
    }

    private function now(string $modify = 'now'): string
    {
        return (new \DateTimeImmutable($modify))->format(DATE_ATOM);
    }

    public function testAValidReadingIsStoredForItsMinuteAndMarksTheDeviceAsReporting(): void
    {
        $at = new \DateTimeImmutable('-2 minutes');
        [$status, , $body] = $this->post(['device' => 'AC-301', 'watts' => 1480, 'at' => $at->format(DATE_ATOM)], $this->deviceKey);
        self::assertSame(200, $status, json_encode($body) ?: '');
        self::assertSame($at->format('Y-m-d H:i:00'), $body['data']['stored_at']);
        // A second reading in the same minute replaces the first: one row per device per minute.
        $this->post(['device' => 'AC-301', 'watts' => 1500.5, 'at' => $at->format(DATE_ATOM)], $this->deviceKey);
        $rows = $this->pdo()->query("SELECT watts FROM energy_readings r JOIN devices d ON d.id = r.device_id WHERE d.name = 'AC-301'")->fetchAll();
        self::assertCount(1, $rows);
        self::assertEqualsWithDelta(1500.5, (float) $rows[0]['watts'], 0.001);
        self::assertNotNull($this->pdo()->query("SELECT sensor_seen_at FROM devices WHERE name = 'AC-301'")->fetchColumn());
    }

    public function testAZoneSensorLogsOccupancy(): void
    {
        [$status] = $this->post(['zone' => 'Room 301', 'occupied' => true], $this->zoneKey);
        self::assertSame(200, $status);
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM occupancy_log WHERE source = 'SENSOR' AND occupied = 1")->fetchColumn());
        self::assertSame(1, (int) $this->pdo()->query("SELECT occupied FROM zones WHERE name = 'Room 301'")->fetchColumn());
    }

    public function testWrongMissingOrOtherKeysAre401(): void
    {
        $reading = ['device' => 'AC-301', 'watts' => 100];
        self::assertSame(401, $this->post($reading, '')[0], 'no key');
        self::assertSame(401, $this->post($reading, 'esk_' . str_repeat('0', 64))[0], 'unknown key');
        self::assertSame(401, $this->post($reading, 'not-a-key')[0], 'malformed key');
        self::assertSame(401, $this->post(['device' => 'AC-302', 'watts' => 100], $this->deviceKey)[0], 'another device');
        self::assertSame(401, $this->post(['zone' => 'Room 302', 'occupied' => true], $this->zoneKey)[0], 'another zone');
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn());
    }

    public function testTheOtherKeyHeaderWorksToo(): void
    {
        [$status] = $this->call('POST', 'api/readings.php', ['device' => 'AC-301', 'watts' => 10], '', ['X-Sensor-Key' => $this->deviceKey]);
        self::assertSame(200, $status);
    }

    public function testBadValuesAre400(): void
    {
        foreach ([
            ['device' => 'AC-301', 'watts' => -5],
            ['device' => 'AC-301', 'watts' => 99999],
            ['device' => 'AC-301', 'watts' => '1480'],
            ['device' => 'AC-301', 'watts' => 1480, 'at' => $this->now('-2 hours')],
            ['device' => 'AC-301', 'watts' => 1480, 'at' => $this->now('+10 minutes')],
            ['device' => 'AC-301', 'watts' => 1480, 'at' => '2027-01-05 09:30'],
        ] as $i => $reading) {
            self::assertSame(400, $this->post($reading, $this->deviceKey)[0], "case $i");
        }
        self::assertSame(400, $this->post(['zone' => 'Room 301', 'occupied' => 'yes'], $this->zoneKey)[0]);
        self::assertSame(400, $this->post('not json', $this->deviceKey)[0]);
        self::assertSame(413, $this->post(['device' => 'AC-301', 'watts' => 1, 'pad' => str_repeat('x', 3000)], $this->deviceKey)[0]);
    }

    public function testTheSixtyFirstRequestInAMinuteIs429(): void
    {
        $this->pdo()->prepare('UPDATE sensor_keys SET window_start = NOW(), window_count = 60')->execute();
        [$status, $headers] = $this->post(['device' => 'AC-301', 'watts' => 100], $this->deviceKey);
        self::assertSame(429, $status);
        self::assertStringContainsString('Retry-After: 60', $headers);
    }

    public function testARevokedKeyStopsWorkingAndOnlyItsHashIsStored(): void
    {
        $hashes = $this->pdo()->query('SELECT key_hash FROM sensor_keys')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotContains($this->deviceKey, $hashes);
        self::assertContains(hash('sha256', $this->deviceKey), $hashes);

        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $list] = $this->call('GET', 'api/sensor-keys.php');
        self::assertStringNotContainsString($this->deviceKey, (string) json_encode($list));
        $id = (int) $this->pdo()->query('SELECT k.id FROM sensor_keys k JOIN devices d ON d.id = k.device_id')->fetchColumn();
        [$status] = $this->call('DELETE', "api/sensor-keys.php?id=$id", null, $csrf);
        self::assertSame(200, $status);
        $this->cookie = '';
        self::assertSame(401, $this->post(['device' => 'AC-301', 'watts' => 100], $this->deviceKey)[0]);
    }

    /** J-3: every owner makes keys for their own devices and rooms; nobody else's can be reached, by id or by name. */
    public function testAnOwnerMakesKeysForTheirOwnPlaceOnly(): void
    {
        $pdo = $this->pdo();
        $ids = [];
        foreach (['a', 'b'] as $who) {
            $this->addUser("keys-$who@test.local", 'Keys#Pass1');
            $pdo->exec("INSERT INTO sites (name, type, created_by) SELECT 'Keys home', 'HOME', id FROM users WHERE email = 'keys-$who@test.local'");
            $site = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Bedroom', '1', 'HOME_ROOM', MD5(RAND()))");
            $zone = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt) VALUES ($zone, 'AC', 'HVAC', 1000)");
            $ids[$who] = ['zone' => $zone, 'device' => (int) $pdo->lastInsertId(), 'site' => $site];
        }
        $csrf = $this->logIn('keys-a@test.local', 'Keys#Pass1');
        self::assertSame([200, []], [$this->call('GET', 'api/sensor-keys.php')[0], $this->call('GET', 'api/sensor-keys.php')[2]['data']], 'none of the UIU keys');
        [$status, , $made] = $this->call('POST', 'api/sensor-keys.php', ['device' => 'AC'], $csrf);
        self::assertSame(201, $status, 'the other home\'s AC does not make the name unclear');
        self::assertSame($ids['a']['site'], $made['data']['site_id']);
        self::assertSame(201, $this->call('POST', 'api/sensor-keys.php', ['zone_id' => $ids['a']['zone']], $csrf)[0]);
        foreach ([['device_id' => $ids['b']['device']], ['zone_id' => $ids['b']['zone']], ['device' => 'AC-301'], ['zone' => 'Room 301'], ['device_id' => '1'], []] as $input) {
            self::assertSame(400, $this->call('POST', 'api/sensor-keys.php', $input, $csrf)[0], (string) json_encode($input));
        }
        self::assertSame(403, $this->call('POST', 'api/sensor-keys.php', ['device' => 'AC'], 'wrong')[0], 'CSRF');
        $uiuKey = (int) $pdo->query('SELECT MIN(id) FROM sensor_keys')->fetchColumn();
        self::assertSame(404, $this->call('DELETE', "api/sensor-keys.php?id=$uiuKey", null, $csrf)[0]);

        $this->cookie = '';
        self::assertSame(200, $this->post(['device' => 'AC', 'watts' => 900], $made['data']['key'])[0]);
        self::assertSame([$ids['a']['device']], array_map(intval(...), $pdo->query('SELECT device_id FROM energy_readings')->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(401, $this->post(['device' => 'AC-301', 'watts' => 900], $made['data']['key'])[0]);
    }

    /** L3: the key of a room that is set aside still works, so its owner must see it and be able to stop it. */
    public function testTheOwnerSeesAndRevokesTheKeysOfRoomsSetAside(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM users WHERE email = 'keys-aside@test.local'");
        $this->addUser('keys-aside@test.local', 'Keys#Pass1');
        $pdo->exec("INSERT INTO sites (name, type, created_by) SELECT 'Aside home', 'HOME', id FROM users WHERE email = 'keys-aside@test.local'");
        $site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO sites (name, type, created_by, parked_for) SELECT name, type, created_by, id FROM sites WHERE id = $site");
        $aside = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($site, 'Attic', '1', 'HOME_ROOM', MD5(RAND()))");
        $zone = (int) $pdo->lastInsertId();
        $csrf = $this->logIn('keys-aside@test.local', 'Keys#Pass1');
        $made = $this->call('POST', 'api/sensor-keys.php', ['zone_id' => $zone], $csrf)[2]['data'];
        $pdo->exec("UPDATE zones SET site_id = $aside WHERE id = $zone");

        $list = $this->call('GET', 'api/sensor-keys.php')[2]['data'];
        self::assertSame([[$made['id'], true]], array_map(static fn (array $k): array => [$k['id'], $k['set_aside']], $list));
        self::assertSame(400, $this->call('POST', 'api/sensor-keys.php', ['zone_id' => $zone], $csrf)[0], 'no new key for it');
        self::assertSame(200, $this->call('DELETE', "api/sensor-keys.php?id={$made['id']}", null, $csrf)[0]);
        $this->cookie = '';
        self::assertSame(401, $this->post(['zone' => 'Attic', 'occupied' => true], $made['key'])[0]);
    }

    public function testManagersAndGuestsGetNoKeys(): void
    {
        $this->addUser('keys-admin@test.local', 'Keys#Pass1');
        $this->pdo()->exec("UPDATE users SET role = 'ADMIN' WHERE email = 'keys-admin@test.local'");
        self::assertSame(401, $this->call('GET', 'api/sensor-keys.php')[0]);
        $csrf = $this->logIn('keys-admin@test.local', 'Keys#Pass1');
        self::assertSame(403, $this->call('GET', 'api/sensor-keys.php')[0]);
        self::assertSame(403, $this->call('POST', 'api/sensor-keys.php', ['device' => 'AC-302'], $csrf)[0]);
    }
}
