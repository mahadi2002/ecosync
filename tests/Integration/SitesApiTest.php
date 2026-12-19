<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-110 over HTTP: api/sites.php, api/floors.php and api/units.php answer 201/200 for the
 * site's creator and the Super Admin, 403 for anyone else and without the CSRF token, and the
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
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $this->addAdmin(self::OWNER, self::PASSWORD);
        $this->addAdmin(self::OTHER, self::PASSWORD);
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

    public function testOwnerOtherUserAndSuperAdmin(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $b = $this->building($csrf, 'Owner tower');
        self::assertSame(403, $this->call('POST', 'api/sites.php', ['name' => 'No token', 'type' => 'HOME'])[0], 'CSRF on every write');
        self::assertSame(200, $this->call('PUT', "api/sites.php?id={$b['site']}", ['name' => 'Owner tower 2'], $csrf)[0]);

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        [, , $list] = $this->call('GET', 'api/sites.php');
        $mine = array_column($list['data'], null, 'id')[$b['site']];
        self::assertSame('Owner tower 2', $mine['name'], 'anyone logged in may read');
        self::assertFalse($mine['can_manage']);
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
            self::assertSame(403, $this->call($method, $path, $body, $csrf)[0], "$method $path by another user");
        }
        self::assertSame(201, $this->call('POST', 'api/sites.php', ['name' => 'Other home', 'type' => 'HOME'], $csrf)[0], 'any active user creates a site');

        $this->cookie = '';
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        [$status, , $body] = $this->call('PUT', "api/units.php?id={$b['unit']}", ['name' => 'Office 102'], $csrf);
        self::assertSame(200, $status, 'the Super Admin manages every site');
        self::assertSame('Office 102', $body['data']['name']);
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
        $room301 = array_column($zones['data'], null, 'name')['Room 301'];
        self::assertSame(3, $room301['floor']);
        self::assertSame(['UIU campus', 'Floor 3', 'Floor 3'], [$room301['site_name'], $room301['floor_name'], $room301['unit_name']]);
        $rooms = array_values(array_filter($zones['data'], static fn (array $z): bool => $z['name'] === 'Room 1'));
        self::assertSame(['Site A', 'Site B'], array_column($rooms, 'site_name'));

        [, , $dashboard] = $this->call('GET', 'api/dashboard.php');
        $zone = array_column($dashboard['data']['zones'], null, 'name')['Lab 4'];
        self::assertSame('Floor 4', $zone['floor_name']);
        self::assertSame('Floor 4', $zone['unit_name']);
        self::assertSame('UIU campus', $zone['site_name']);
        self::assertIsInt($zone['site_id']);
        self::assertArrayHasKey('load_watts', $zone, 'the old fields stay');
    }
}
