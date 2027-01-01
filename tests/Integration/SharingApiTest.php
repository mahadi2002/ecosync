<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Sharing a place over HTTP (CR-002): who gets in, what they reach, and that they are out at once when removed. */
final class SharingApiTest extends HttpApiTestCase
{
    private const PASSWORD = 'Share@Api2026';
    private const OWNER = 'owner@share.test';
    private const GUEST = 'guest@share.test';
    private const THIRD = 'third@share.test';

    private int $site;
    private int $lamp;
    private int $fridge;
    private int $guest;
    private string $owners = '';

    protected function setUp(): void
    {
        self::setUpBeforeClass();
        $pdo = $this->pdo();
        foreach ([self::OWNER, self::GUEST, self::THIRD] as $email) {
            $this->addUser($email, self::PASSWORD);
        }
        $id = fn (string $email): int => (int) $pdo->query("SELECT id FROM users WHERE email = '$email'")->fetchColumn();
        $this->guest = $id(self::GUEST);
        $pdo->exec("INSERT INTO sites (name, type, created_by) VALUES ('Lake home', 'HOME', {$id(self::OWNER)})");
        $this->site = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($this->site, 'Bedroom', '1', 'OFFICE', REPEAT('s', 32))");
        $room = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES ($room, 'Lamp', 'LIGHTING', 60, 'ON')");
        $this->lamp = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state, safety_critical) VALUES ($room, 'Oxygen', 'OTHER', 90, 'ON', 1)");
        $this->fridge = (int) $pdo->lastInsertId();
        $this->startServer();
    }

    /** @param array<string, mixed>|null $body @return array{0: int, 1: mixed} */
    private function ask(string $method, string $path, ?array $body = null, string $csrf = ''): array
    {
        [$status, , $answer] = $this->call($method, $path, $body, $csrf);
        return [$status, $answer['data'] ?? $answer['error'] ?? null];
    }

    private function as(string $email): string
    {
        $this->cookie = '';
        return $this->logIn($email, self::PASSWORD);
    }

    private function invite(bool $canSwitch, int $uses = 1): string
    {
        $csrf = $this->as(self::OWNER);
        [$status, $made] = $this->ask('POST', 'api/sharing.php', ['action' => 'invite', 'site_id' => $this->site, 'can_switch' => $canSwitch, 'uses' => $uses], $csrf);
        self::assertSame(201, $status);
        self::assertMatchesRegularExpression('/^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$/', $made['code']);
        return $made['code'];
    }

    private function joinAs(string $email, string $code): string
    {
        $csrf = $this->as($email);
        self::assertSame(200, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $csrf)[0]);
        return $csrf;
    }

    public function testAViewerSeesThePlaceAndChangesNothing(): void
    {
        $code = $this->invite(false);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM place_invites WHERE code_hash = '$code'")->fetchColumn(), 'only a hash is stored');
        $csrf = $this->as(self::GUEST);
        self::assertSame([], $this->ask('GET', 'api/sites.php')[1], 'nothing before joining');
        [, $look] = $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => strtolower(str_replace('-', ' ', $code))], $csrf);
        self::assertSame(['Lake home', false, false], [$look['place'], $look['can_switch'], $look['own']], 'typed any way');
        self::assertSame(403, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code])[0], 'CSRF on every write');
        self::assertSame(200, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $csrf)[0]);

        self::assertSame(['Lake home'], array_column($this->ask('GET', 'api/sites.php')[1], 'name'));
        [, $zones] = $this->ask('GET', 'api/zones.php');
        self::assertSame([false, null], [$zones[0]['can_manage'], $zones[0]['qr_token']], 'no door code, which marks a room without a sign-in');
        [, $board] = $this->ask('GET', 'api/dashboard.php');
        self::assertSame([false, false], array_column($board['zones'][0]['devices'], 'can_manage'));
        foreach (['api/energy.php', 'api/day.php', 'api/alerts.php', 'api/activity.php', 'api/reports/weekly.php', 'api/reports/monthly.php', 'api/reports/yearly.php', 'api/home-bill.php', 'api/budget.php', 'api/estimated-savings.php', 'api/power-cut.php', 'api/comfort.php', 'api/schedules.php', 'api/solar.php', 'api/notifications.php', 'api/setup.php', 'api/charge-jobs.php'] as $path) {
            self::assertSame(200, $this->ask('GET', $path)[0], $path);
        }
        self::assertFalse($this->ask('GET', 'api/setup.php')[1]['needs_setup'], 'a guest has a place to look at');
        $this->assertOwnerOnly($csrf);
        self::assertSame(404, $this->ask('POST', "api/devices/toggle.php?id=$this->lamp", ['state' => 'OFF'], $csrf)[0], 'looking is not switching');
        self::assertSame('ON', $this->state($this->lamp));
    }

    public function testASwitcherSwitchesButNeverASafetyCriticalDeviceOff(): void
    {
        $csrf = $this->joinAs(self::GUEST, $this->invite(true));
        self::assertSame(200, $this->ask('POST', "api/devices/toggle.php?id=$this->lamp", ['state' => 'OFF'], $csrf)[0]);
        self::assertSame('OFF', $this->state($this->lamp));
        self::assertSame(403, $this->ask('POST', "api/devices/toggle.php?id=$this->fridge", ['state' => 'OFF'], $csrf)[0]);
        self::assertSame('ON', $this->state($this->fridge));
        [, $board] = $this->ask('GET', 'api/dashboard.php');
        self::assertEqualsCanonicalizing(['Lamp' => true, 'Oxygen' => false], array_column($board['zones'][0]['devices'], 'can_manage', 'name'));
        $this->assertOwnerOnly($csrf);

        // The owner takes the right away, then the person: both count from the next click, in the open session.
        $guest = $this->cookie;
        $own = $this->as(self::OWNER);
        self::assertSame(200, $this->ask('PUT', "api/sharing.php?site_id=$this->site&user_id=$this->guest", ['can_switch' => false], $own)[0]);
        $owner = $this->cookie;
        $this->cookie = $guest;
        self::assertSame(404, $this->ask('POST', "api/devices/toggle.php?id=$this->lamp", ['state' => 'ON'], $csrf)[0]);
        $this->cookie = $owner;
        self::assertSame(200, $this->ask('DELETE', "api/sharing.php?site_id=$this->site&user_id=$this->guest", null, $own)[0]);
        $this->cookie = $guest;
        self::assertSame([], $this->ask('GET', 'api/sites.php')[1], 'out at once');
        self::assertSame(404, $this->ask('POST', 'api/sharing.php', ['action' => 'view', 'site_id' => $this->site], $csrf)[0]);
    }

    /** Everything that stays with the owner, tried by a member. */
    private function assertOwnerOnly(string $csrf): void
    {
        $zone = (int) $this->pdo()->query("SELECT id FROM zones WHERE site_id = $this->site")->fetchColumn();
        $before = $this->pdo()->query('SELECT (SELECT COUNT(*) FROM devices), (SELECT COUNT(*) FROM zones), (SELECT COUNT(*) FROM place_invites), (SELECT COUNT(*) FROM sensor_keys), (SELECT COUNT(*) FROM rules)')->fetch(\PDO::FETCH_NUM);
        foreach ([
            ['PUT', "api/sites.php?id=$this->site", ['name' => 'Mine now']], ['PATCH', "api/sites.php?id=$this->site", ['solar_kw' => 9]], ['DELETE', "api/sites.php?id=$this->site", null],
            ['POST', 'api/devices.php', ['zone_id' => $zone, 'name' => 'X', 'category' => 'OTHER', 'rated_watt' => 10]], ['DELETE', "api/devices.php?id=$this->lamp", null],
            ['PATCH', "api/zones.php?id=$zone", ['action' => 'new_qr']], ['DELETE', "api/zones.php?id=$zone", null],
            ['PUT', "api/after-hours.php?site_id=$this->site", ['work_start' => '08:00', 'work_end' => '18:00', 'work_days' => ['MON'], 'grace_minutes' => 5]],
            ['PUT', "api/after-hours.php?device_id=$this->lamp", ['auto_off' => true]],
            ['POST', 'api/alerts.php', ['all' => true]],
            ['POST', 'api/sharing.php', ['action' => 'invite', 'site_id' => $this->site, 'can_switch' => true, 'uses' => 50]],
            ['PUT', "api/sharing.php?site_id=$this->site&user_id=$this->guest", ['can_switch' => true]],
            ['POST', 'api/sensor-keys.php', ['kind' => 'device', 'id' => $this->lamp, 'device_id' => $this->lamp]],
            ['POST', 'api/simulation/control.php', ['action' => 'step']], ['POST', 'api/rules.php', ['name' => 'x']],
            ['POST', 'api/plan.php', ['site_id' => $this->site, 'level' => 'ROOM']],
            ['POST', 'api/schedules.php', ['device_id' => $this->lamp, 'on_at' => '08:00', 'off_at' => '09:00', 'days' => ['MON']]],
            ['PUT', "api/schedules.php?device_id=$this->lamp", ['on_at' => '08:00', 'off_at' => '09:00', 'days' => ['MON']]],
            ['POST', 'api/power-cut.php', ['site_id' => $this->site, 'action' => 'start']],
            ['POST', 'api/place-rules.php', ['site_id' => $this->site, 'name' => 'x']],
        ] as [$method, $path, $body]) {
            $status = $this->ask($method, $path, $body, $csrf)[0];
            self::assertContains($status, [400, 403, 404, 405], "$method $path must be refused");
        }
        self::assertSame($before, $this->pdo()->query('SELECT (SELECT COUNT(*) FROM devices), (SELECT COUNT(*) FROM zones), (SELECT COUNT(*) FROM place_invites), (SELECT COUNT(*) FROM sensor_keys), (SELECT COUNT(*) FROM rules)')->fetch(\PDO::FETCH_NUM));
        self::assertSame(['Lake home', null, null], $this->pdo()->query("SELECT name, solar_kw, power_cut_since FROM sites WHERE id = $this->site")->fetch(\PDO::FETCH_NUM));
    }

    public function testACodeIsUsedOnceEndsAndCannotBeGuessed(): void
    {
        $code = $this->invite(false);
        self::assertSame(404, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $this->as(self::OWNER))[0], 'not into one\'s own place');
        $this->joinAs(self::GUEST, $code);
        $csrf = $this->as(self::THIRD);
        [$used, $why] = $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $csrf);
        self::assertSame(404, $used);
        self::assertSame([404, $why], $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => 'AAAA-BBBB-CCCC'], $csrf), 'a used and a wrong code sound the same');
        for ($i = 0; $i < 8; $i++) {
            $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => "AAAA-BBBB-CCC$i"], $csrf);
        }
        self::assertSame(429, $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => 'AAAA-BBBB-DDDD'], $csrf)[0]);
        $this->pdo()->exec('DELETE FROM login_attempts');

        foreach (['UPDATE place_invites SET expires_at = NOW() - INTERVAL 1 SECOND', "UPDATE users SET status = 'INACTIVE' WHERE email = '" . self::OWNER . "'"] as $change) {
            $late = $this->invite(false);
            $this->pdo()->exec($change);
            self::assertSame(404, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $late], $this->as(self::THIRD))[0], $change);
        }
        $this->as(self::GUEST);
        self::assertSame([], $this->ask('GET', 'api/sites.php')[1], 'a place whose owner is switched off is closed to its members');
        [$status] = $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => ['x']], $this->as(self::THIRD));
        self::assertSame(400, $status);
    }

    /** Two households are never added up: the pages show one's own places or the shared one. */
    public function testNobodyComesBackWithACodeForSeveralPeople(): void
    {
        $member = "api/sharing.php?site_id=$this->site&user_id=$this->guest";
        $join = fn (string $code): int => $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $this->as(self::GUEST))[0];
        $may = fn (): string => (string) $this->pdo()->query("SELECT can_switch FROM place_members WHERE site_id = $this->site AND user_id = $this->guest")->fetchColumn();

        $look = $this->invite(false, 5);
        $switch = $this->invite(true, 5);
        $this->joinAs(self::GUEST, $switch);
        self::assertSame('1', $may());
        self::assertSame(200, $this->ask('PUT', $member, ['can_switch' => false], $this->as(self::OWNER))[0]);
        self::assertSame(404, $join($switch), 'the code that lets people switch is withdrawn');
        self::assertSame('0', $may(), 'so they only look');

        self::assertSame(200, $this->ask('DELETE', $member, null, $this->as(self::OWNER))[0]);
        self::assertSame(404, $join($look), 'every open code of the place is withdrawn');
        self::assertSame('', $may(), 'and they stay out');

        $this->joinAs(self::GUEST, $this->invite(false, 5));
        $open = $this->invite(false, 5);
        self::assertSame(200, $this->ask('DELETE', $member, null, $this->as(self::GUEST))[0], 'somebody who leaves');
        self::assertSame(200, $join($open), 'closes nobody else\'s invitation');
    }

    public function testOneOwnPlacesAndASharedOneAreKeptApart(): void
    {
        $code = $this->invite(true, 5);
        $csrf = $this->as(self::GUEST);
        self::assertSame(201, $this->ask('POST', 'api/sites.php', ['name' => 'My flat', 'type' => 'FLAT'], $csrf)[0]);
        self::assertSame(200, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $csrf)[0]);
        $names = fn (): array => array_column($this->ask('GET', 'api/sites.php')[1], 'name');
        self::assertSame(['Lake home'], $names(), 'joining opens the place');
        self::assertSame('Lake home', $this->ask('GET', 'api/auth/me.php')[1]['shared_place']['name']);
        self::assertSame([200, []], $this->ask('GET', 'api/after-hours.php'), 'no questions about one\'s own devices on somebody else\'s pages');
        self::assertSame(200, $this->ask('POST', 'api/sharing.php', ['action' => 'view', 'site_id' => null], $csrf)[0]);
        self::assertSame(['My flat'], $names());
        self::assertNull($this->ask('GET', 'api/auth/me.php')[1]['shared_place']);
        self::assertSame(404, $this->ask('POST', 'api/sharing.php', ['action' => 'view', 'site_id' => 1], $csrf)[0], 'not just any place');
        self::assertSame(200, $this->ask('POST', 'api/sharing.php', ['action' => 'join', 'code' => $code], $csrf)[0]);
        self::assertSame(4, (int) $this->pdo()->query('SELECT uses_left FROM place_invites')->fetchColumn(), 'joining twice uses it once');

        [, $mine] = $this->ask('GET', 'api/sharing.php');
        self::assertSame(['My flat'], array_column($mine['places'], 'name'));
        self::assertSame(200, $this->ask('DELETE', "api/sharing.php?site_id=$this->site&user_id=$this->guest", null, $csrf)[0], 'a member leaves');
        self::assertSame(['My flat'], $names());
    }

    public function testManagersAndTheDemoAccountShareNothing(): void
    {
        $this->cookie = '';
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->ask('GET', 'api/sharing.php')[0]);
        self::assertSame(403, $this->ask('POST', 'api/sharing.php', ['action' => 'look', 'code' => 'AAAA-BBBB-CCCC'], $csrf)[0]);
        // Somebody who became an Admin keeps no door into the place.
        $code = $this->invite(true);
        $this->joinAs(self::GUEST, $code);
        $this->pdo()->exec("UPDATE users SET role = 'ADMIN' WHERE id = $this->guest");
        $csrf = $this->as(self::GUEST);
        self::assertSame(403, $this->ask('GET', 'api/dashboard.php')[0]);
        self::assertSame(403, $this->ask('POST', "api/devices/toggle.php?id=$this->lamp", ['state' => 'OFF'], $csrf)[0]);
    }

    private function state(int $device): string
    {
        return (string) $this->pdo()->query("SELECT state FROM devices WHERE id = $device")->fetchColumn();
    }
}
