<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-110 over HTTP: api/sites.php, api/floors.php and api/units.php answer 201/200 for the
 * site's creator, the answer of an id that does not exist for anyone else, 403 without the CSRF token, and the
 * zone list and the dashboard carry the site, floor and unit of every zone.
 */
final class SitesApiTest extends HttpApiTestCase
{
    private const OWNER = 'owner@sites-api.test';
    private const OTHER = 'other@sites-api.test';
    private const PASSWORD = 'Sites@Api2026';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM login_attempts');
        $pdo->exec('DELETE FROM devices WHERE zone_id > 5');
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $this->addUser(self::OWNER, self::PASSWORD);
        $this->addUser(self::OTHER, self::PASSWORD);
        $this->startServer();
    }

    /** @return array{site: int, floor: int, unit: int} built by OWNER over the API */
    private function building(string $csrf, string $name): array
    {
        [$status, , $site] = $this->call('POST', 'api/sites.php', ['name' => $name, 'type' => 'OFFICE_BUILDING'], $csrf);
        self::assertSame(201, $status, 'create site');
        [$status, , $floor] = $this->call('POST', 'api/floors.php', ['site_id' => $site['data']['id'], 'label' => 'Level 1'], $csrf);
        self::assertSame(201, $status, 'create floor');
        [$status, , $unit] = $this->call('POST', 'api/units.php', ['floor_id' => $floor['data']['id'], 'name' => 'Office 101', 'type' => 'OFFICE'], $csrf);
        self::assertSame(201, $status, 'create unit');
        return ['site' => $site['data']['id'], 'floor' => $floor['data']['id'], 'unit' => $unit['data']['id']];
    }

    /** CR-002: a Space is seen and changed by its owner only; another User and the Super Admin get nothing. */
    public function testOwnerOtherUserAndSuperAdmin(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $b = $this->building($csrf, 'Owner tower');
        self::assertSame(403, $this->call('POST', 'api/sites.php', ['name' => 'No token', 'type' => 'HOME'])[0], 'CSRF on every write');
        self::assertSame(200, $this->call('PUT', "api/sites.php?id={$b['site']}", ['name' => 'Owner tower 2'], $csrf)[0]);
        [, , $list] = $this->call('GET', 'api/sites.php');
        self::assertSame(['Owner tower 2'], array_column($list['data'], 'name'), 'the owner sees only their own Space');

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        [, , $list] = $this->call('GET', 'api/sites.php');
        self::assertSame([], $list['data'], "another User does not see the owner's Space");
        foreach ([
            ['PUT', "api/sites.php?id={$b['site']}", ['name' => 'Mine now']],
            ['DELETE', "api/sites.php?id={$b['site']}", null],
            ['POST', 'api/floors.php', ['site_id' => $b['site'], 'label' => 'Roof']],
            ['PUT', "api/floors.php?id={$b['floor']}", ['label' => 'X']],
            ['DELETE', "api/floors.php?id={$b['floor']}", null],
            ['POST', 'api/units.php', ['floor_id' => $b['floor'], 'name' => 'Shop']],
            ['PUT', "api/units.php?id={$b['unit']}", ['name' => 'X']],
            ['DELETE', "api/units.php?id={$b['unit']}", null],
            ['POST', 'api/zones.php', ['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $b['unit']]],
        ] as [$method, $path, $body]) {
            // SEC-10: word for word what an id that does not exist gets (400 when it was sent in the body).
            $none = str_replace([(string) $b['site'], (string) $b['floor'], (string) $b['unit']], '999999', $path);
            $bodyNone = $body === null ? null : array_replace($body, array_fill_keys(array_intersect(['site_id', 'floor_id', 'unit_id'], array_keys($body)), 999999));
            [$status, , $answer] = $this->call($method, $path, $body, $csrf);
            self::assertSame($method === 'POST' ? 400 : 404, $status, "$method $path by another user");
            self::assertSame($answer, $this->call($method, $none, $bodyNone, $csrf)[2], "$method $path");
        }
        self::assertSame(201, $this->call('POST', 'api/sites.php', ['name' => 'Other home', 'type' => 'HOME'], $csrf)[0], 'any active User creates a site');

        $this->cookie = '';
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        foreach (['api/sites.php', 'api/zones.php', 'api/devices.php', 'api/dashboard.php', 'api/energy.php', 'api/day.php', 'api/alerts.php', 'api/activity.php', 'api/reports/weekly.php'] as $path) {
            self::assertSame(403, $this->call('GET', $path)[0], "the Super Admin gets no Space data: $path");
        }
        self::assertSame(403, $this->call('PUT', "api/units.php?id={$b['unit']}", ['name' => 'Office 102'], $csrf)[0], 'nor changes one');

        $this->cookie = '';
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        self::assertSame(409, $this->call('DELETE', "api/floors.php?id={$b['floor']}", null, $csrf)[0], 'a floor with a unit is not empty');
        self::assertSame(200, $this->call('DELETE', "api/units.php?id={$b['unit']}", null, $csrf)[0]);
        self::assertSame(200, $this->call('DELETE', "api/floors.php?id={$b['floor']}", null, $csrf)[0]);
        self::assertSame(200, $this->call('DELETE', "api/sites.php?id={$b['site']}", null, $csrf)[0]);
    }

    public function testRoomNamesAreUniquePerSiteAndListsCarryThePlace(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $a = $this->building($csrf, 'Site A');
        $b = $this->building($csrf, 'Site B');

        self::assertSame(201, $this->call('POST', 'api/zones.php', ['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $a['unit']], $csrf)[0]);
        self::assertSame(201, $this->call('POST', 'api/zones.php', ['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $b['unit']], $csrf)[0]);
        [$status, , $body] = $this->call('POST', 'api/zones.php', ['name' => 'Room 1', 'type' => 'OFFICE', 'unit_id' => $a['unit']], $csrf);
        self::assertSame(409, $status, 'the same name twice in one site');
        self::assertStringContainsString('Room 1', $body['error']);
        self::assertSame(400, $this->call('POST', 'api/sites.php', ['name' => '', 'type' => 'HOME'], $csrf)[0]);
        self::assertSame(409, $this->call('POST', 'api/floors.php', ['site_id' => $a['site'], 'label' => 'Level 1'], $csrf)[0]);

        [, , $zones] = $this->call('GET', 'api/zones.php');
        self::assertSame(['Site A', 'Site B'], array_column($zones['data'], 'site_name'), 'only the owner\'s rooms');

        $this->cookie = '';
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $zones] = $this->call('GET', 'api/zones.php');
        $room301 = array_column($zones['data'], null, 'name')['Room 301'];
        self::assertSame(3, $room301['floor']);
        self::assertSame(['UIU campus', 'Floor 3', 'Floor 3'], [$room301['site_name'], $room301['floor_name'], $room301['unit_name']]);
        self::assertNotContains('Room 1', array_column($zones['data'], 'name'), 'the UIU account does not see the owner\'s rooms');

        [, , $dashboard] = $this->call('GET', 'api/dashboard.php');
        $zone = array_column($dashboard['data']['zones'], null, 'name')['Lab 4'];
        self::assertSame('Floor 4', $zone['floor_name']);
        self::assertSame('Floor 4', $zone['unit_name']);
        self::assertSame('UIU campus', $zone['site_name']);
        self::assertIsInt($zone['site_id']);
        self::assertArrayHasKey('load_watts', $zone, 'the old fields stay');
    }

    /**
     * SCRUM-129 and CR-002: the dashboard and the room list carry only the viewer's own rooms, each saying
     * whether the viewer may manage it, and the server refuses a switch in someone else's Space.
     */
    public function testListsSayWhichRoomsTheUserMayManage(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $b = $this->building($csrf, 'Owner flat');
        [$status, , $room] = $this->call('POST', 'api/zones.php', ['name' => 'Study', 'type' => 'OFFICE', 'unit_id' => $b['unit']], $csrf);
        self::assertSame(201, $status, 'create room');
        $roomId = $room['data']['id'];
        [$status, , $device] = $this->call('POST', 'api/devices.php', ['zone_id' => $roomId, 'name' => 'Study fan', 'category' => 'FAN', 'rated_watt' => 75], $csrf);
        self::assertSame(201, $status, 'create device');
        [, , $mine] = $this->call('GET', 'api/dashboard.php');
        self::assertSame([$roomId], array_column($mine['data']['zones'], 'id'), 'the owner sees their own room only');
        self::assertTrue($mine['data']['zones'][0]['can_manage']);
        [, , $list] = $this->call('GET', 'api/zones.php');
        self::assertTrue(array_column($list['data'], null, 'id')[$roomId]['can_manage']);

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        [, , $dashboard] = $this->call('GET', 'api/dashboard.php');
        self::assertSame([], $dashboard['data']['zones'], "another User sees neither the owner's rooms nor UIU campus");
        self::assertSame(0, $dashboard['data']['kpis']['active_load']['devices_total']);
        [, , $devices] = $this->call('GET', 'api/devices.php');
        self::assertSame([], $devices['data']);
        self::assertSame(404, $this->call('GET', "api/devices.php?zone_id=$roomId")[0], "another User's room is not there");
        self::assertSame(404, $this->call('POST', "api/devices/toggle.php?id={$device['data']['id']}", ['state' => 'ON'], $csrf)[0], 'and the server refuses the switch');
    }
}
