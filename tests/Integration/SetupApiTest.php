<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-112 over HTTP: api/setup.php saves a whole place for an ordinary active user, the place
 * shows on the dashboard under its site, floor and unit, the creator then manages its devices
 * through api/devices.php while other users get 403, the campus rules stay as they were, and the
 * demo account stays read-only. The browser test of the wizard is tests/browser/setup-wizard.mjs.
 */
final class SetupApiTest extends HttpApiTestCase
{
    private const OWNER = 'owner@setup-api.test';
    private const OTHER = 'other@setup-api.test';
    private const PASSWORD = 'Setup@Api2026';

    protected function extraEnv(): string
    {
        return "DEMO_EMAIL=demo@setup-api.test\n";
    }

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
        $this->addUser('demo@setup-api.test', self::PASSWORD);
        $this->startServer();
    }

    /** @return array<string, mixed> */
    private static function flat(): array
    {
        return [
            'type' => 'FLAT',
            'name' => 'Flat 7C',
            'rooms' => [
                ['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'appliances' => [
                    ['appliance_key' => 'ceiling_fan', 'count' => 2, 'rated_watt' => 75, 'hours' => 8],
                ]],
                ['name' => 'Living room', 'type' => 'HOME_ROOM', 'appliances' => [
                    ['appliance_key' => 'tv_led_32', 'count' => 1, 'hours' => 4],
                    ['appliance_key' => 'refrigerator', 'count' => 1, 'amps' => 0.7, 'hours' => 24],
                ]],
            ],
        ];
    }

    public function testANewUserSavesAPlaceAndSeesItOnTheDashboard(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        [, , $options] = $this->call('GET', 'api/setup.php');
        self::assertTrue($options['data']['needs_setup'], 'no place yet: the login page opens the wizard');

        self::assertSame(403, $this->call('POST', 'api/setup.php', self::flat())[0], 'CSRF on the save');
        [$status, , $body] = $this->call('POST', 'api/setup.php', ['type' => 'FLAT', 'name' => 'X', 'rooms' => [['name' => 'R', 'appliances' => [['appliance_key' => 'ceiling_fan', 'hours' => 30]]]]], $csrf);
        self::assertSame(400, $status, 'hours above 24');
        self::assertStringContainsString('hours a day', $body['error']);

        [$status, , $body] = $this->call('POST', 'api/setup.php', self::flat(), $csrf);
        self::assertSame(201, $status);
        self::assertSame([1, 1, 2, 4], [$body['data']['floors'], $body['data']['units'], $body['data']['rooms'], $body['data']['devices']]);
        // 2 x 75 W x 8 h + 50 W x 4 h + 154 W x 24 h = 1.2 + 0.2 + 3.696 kWh a day.
        self::assertSame(5.1, $body['data']['estimate']['daily_kwh']);
        [, , $options] = $this->call('GET', 'api/setup.php');
        self::assertFalse($options['data']['needs_setup']);

        [, , $dashboard] = $this->call('GET', 'api/dashboard.php');
        $rooms = array_values(array_filter($dashboard['data']['zones'], static fn (array $z): bool => $z['site_name'] === 'Flat 7C'));
        self::assertSame(['Bedroom', 'Living room'], array_column($rooms, 'name'));
        self::assertSame(['Main floor', 'Flat 7C'], [$rooms[0]['floor_name'], $rooms[0]['unit_name']]);
        self::assertSame(['Ceiling fan 1', 'Ceiling fan 2'], array_column($rooms[0]['devices'], 'name'));
    }

    public function testTheCreatorManagesTheDevicesAndNobodyElseDoes(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        [, , $body] = $this->call('POST', 'api/setup.php', self::flat(), $csrf);
        $siteId = (int) $body['data']['site']['id'];
        $zone = (int) $this->pdo()->query("SELECT id FROM zones WHERE site_id = $siteId AND name = 'Bedroom'")->fetchColumn();
        $fan = (int) $this->pdo()->query("SELECT id FROM devices WHERE zone_id = $zone ORDER BY id LIMIT 1")->fetchColumn();
        $campusZone = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Room 301'")->fetchColumn();
        $campusDevice = (int) $this->pdo()->query("SELECT id FROM devices WHERE name = 'AC-301'")->fetchColumn();

        [$status, , $made] = $this->call('POST', 'api/devices.php', ['zone_id' => $zone, 'appliance_key' => 'led_bulb'], $csrf);
        self::assertSame(201, $status, 'the creator adds a device to a room of their own site');
        self::assertSame(200, $this->call('PUT', "api/devices.php?id=$fan", ['zone_id' => $zone, 'name' => 'Fan by the bed', 'category' => 'FAN', 'rated_watt' => 70], $csrf)[0]);
        self::assertSame(200, $this->call('DELETE', "api/devices.php?id={$made['data']['id']}", null, $csrf)[0], 'the creator deletes in their own site');
        self::assertSame(403, $this->call('DELETE', "api/devices.php?id=$campusDevice", null, $csrf)[0], 'CR-002: campus devices are the UIU account\'s');
        self::assertSame(403, $this->call('POST', 'api/devices.php', ['zone_id' => $campusZone, 'name' => 'Desk lamp', 'category' => 'LIGHTING', 'rated_watt' => 12], $csrf)[0],
            'and nobody else adds one');

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        $fan2 = (int) $this->pdo()->query("SELECT id FROM devices WHERE zone_id = $zone ORDER BY id DESC LIMIT 1")->fetchColumn();
        self::assertSame(403, $this->call('POST', 'api/devices.php', ['zone_id' => $zone, 'appliance_key' => 'led_bulb'], $csrf)[0], 'another user adds nothing to the site');
        self::assertSame(403, $this->call('PUT', "api/devices.php?id=$fan2", ['zone_id' => $zone, 'name' => 'Mine', 'category' => 'FAN', 'rated_watt' => 75], $csrf)[0]);
        self::assertSame(403, $this->call('DELETE', "api/devices.php?id=$fan2", null, $csrf)[0]);
        self::assertSame(403, $this->call('PUT', "api/devices.php?id=$campusDevice", ['zone_id' => $zone, 'name' => 'AC-301', 'category' => 'HVAC', 'rated_watt' => 1500], $csrf)[0],
            'nor moves a campus device into it');

        $this->cookie = '';
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->call('DELETE', "api/devices.php?id=$fan2", null, $csrf)[0], 'the Super Admin manages accounts, not Spaces');
        [, , $options] = $this->call('GET', 'api/setup.php');
        self::assertFalse($options['data']['needs_setup'], 'the Super Admin is never sent to the wizard');
        self::assertFalse($options['data']['can_save']);
        self::assertSame(403, $this->call('POST', 'api/setup.php', self::flat(), $csrf)[0], 'nor saves a place');
    }

    public function testTheDemoAccountCannotSave(): void
    {
        [, , $body] = $this->call('POST', 'api/auth/demo.php', null, $this->csrf());
        $csrf = $body['data']['csrf_token'];
        [, , $options] = $this->call('GET', 'api/setup.php');
        self::assertFalse($options['data']['needs_setup']);
        self::assertFalse($options['data']['can_save']);
        $sites = (int) $this->pdo()->query('SELECT COUNT(*) FROM sites')->fetchColumn();
        self::assertSame(403, $this->call('POST', 'api/setup.php', self::flat(), $csrf)[0]);
        self::assertSame($sites, (int) $this->pdo()->query('SELECT COUNT(*) FROM sites')->fetchColumn());
        self::assertSame(401, (function (): int {
            $this->cookie = '';
            return $this->call('GET', 'api/setup.php')[0];
        })(), 'login required');
    }
}
