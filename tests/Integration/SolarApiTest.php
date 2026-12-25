<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-124 over HTTP: the solar size and battery (PATCH api/sites.php, and the set-up wizard),
 * GET api/solar.php for the dashboard panel, an inverter's POST api/solar-readings.php with a
 * sensor key, and GET api/reports/yearly.php.
 */
final class SolarApiTest extends HttpApiTestCase
{
    private const OWNER = 'owner@solar-api.test';
    private const OTHER = 'other@solar-api.test';
    private const PASSWORD = 'Solar@Api2026';
    private const SUPER = ['superadmin@ecosync.local', 'EcoSync@2026'];
    /** CR-002: the UIU account owns the UIU campus site and runs its sensor keys. */
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['login_attempts', 'sensor_keys', 'site_solar_readings', 'solar_radiation_hours'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('DELETE FROM devices WHERE zone_id > 5');
        $pdo->exec('DELETE FROM zones WHERE id > 5');
        $pdo->exec('DELETE FROM units WHERE site_id > 1');
        $pdo->exec('DELETE FROM floors WHERE site_id > 1');
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('UPDATE sites SET solar_kw = NULL, battery_kwh = NULL');
        $this->addUser(self::OWNER, self::PASSWORD);
        $this->addUser(self::OTHER, self::PASSWORD);
        $this->startServer();
    }

    /** @return array<string, mixed>|null the site's row in GET api/solar.php, null when the viewer does not see it */
    private function solarSite(int $id): ?array
    {
        [$status, , $body] = $this->call('GET', 'api/solar.php');
        self::assertSame(200, $status);
        return array_column($body['data']['sites'], null, 'site_id')[$id] ?? null;
    }

    public function testOnlyTheOwnerSetsTheSize(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        [, , $site] = $this->call('POST', 'api/sites.php', ['name' => 'Rooftop home', 'type' => 'HOME'], $csrf);
        $id = $site['data']['id'];
        self::assertNull($this->solarSite($id)['now'], 'no size and no readings: no solar figures');

        self::assertSame(403, $this->call('PATCH', "api/sites.php?id=$id", ['solar_kw' => 3])[0], 'CSRF');
        [$status, , $body] = $this->call('PATCH', "api/sites.php?id=$id", ['solar_kw' => '3.5', 'battery_kwh' => 5], $csrf);
        self::assertSame(200, $status, json_encode($body) ?: '');
        self::assertEquals(['site_id' => $id, 'solar_kw' => 3.5, 'battery_kwh' => 5], $body['data']); // JSON writes 5.0 as 5
        [$status, , $body] = $this->call('PATCH', "api/sites.php?id=$id", ['battery_kwh' => null], $csrf);
        self::assertSame(['site_id' => $id, 'solar_kw' => 3.5, 'battery_kwh' => null], $body['data'], 'a key left out keeps its value');
        foreach ([['solar_kw' => -1], ['solar_kw' => 'lots'], ['solar_kw' => 5001], ['battery_kwh' => [1]], []] as $bad) {
            self::assertSame(400, $this->call('PATCH', "api/sites.php?id=$id", $bad, $csrf)[0], json_encode($bad) ?: '');
        }
        self::assertSame(404, $this->call('PATCH', 'api/sites.php?id=99999', ['solar_kw' => 1], $csrf)[0]);
        $mine = $this->solarSite($id);
        self::assertTrue($mine['can_manage']);
        self::assertSame(3.5, $mine['solar_kw']);
        self::assertSame('estimated', $mine['now']['solar_basis']);

        $this->cookie = '';
        $csrf = $this->logIn(self::OTHER, self::PASSWORD);
        self::assertSame(404, $this->call('PATCH', "api/sites.php?id=$id", ['solar_kw' => 9], $csrf)[0], 'another user');
        self::assertNull($this->solarSite($id), "CR-002: another User does not see the owner's Space");

        $this->cookie = '';
        $csrf = $this->logIn(...self::SUPER);
        self::assertSame(403, $this->call('PATCH', "api/sites.php?id=$id", ['solar_kw' => 0], $csrf)[0], 'nor does the Super Admin change it');
        self::assertSame(403, $this->call('GET', 'api/solar.php')[0], 'or see it');

        $this->cookie = '';
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        self::assertSame(200, $this->call('PATCH', "api/sites.php?id=$id", ['solar_kw' => 0], $csrf)[0], '0 means none');
        self::assertNull(($this->solarSite($id) ?? ['solar_kw' => 'missing'])['solar_kw']);
    }

    public function testTheWizardSavesAnOptionalSolarSize(): void
    {
        $csrf = $this->logIn(self::OWNER, self::PASSWORD);
        $flat = ['type' => 'FLAT', 'name' => 'Sunny flat', 'rooms' => [
            ['name' => 'Bedroom', 'type' => 'HOME_ROOM', 'appliances' => [['appliance_key' => 'ceiling_fan', 'count' => 1, 'rated_watt' => 75, 'hours' => 8]]],
        ]];
        self::assertSame(400, $this->call('POST', 'api/setup.php', $flat + ['solar_kw' => -2], $csrf)[0]);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM sites WHERE name = 'Sunny flat'")->fetchColumn(), 'nothing saved');
        [$status, , $body] = $this->call('POST', 'api/setup.php', $flat + ['solar_kw' => 2.5], $csrf);
        self::assertSame(201, $status, json_encode($body) ?: '');
        self::assertSame(2.5, $this->solarSite($body['data']['site']['id'])['solar_kw']);
    }

    public function testAnInverterReadingMakesSolarNowMeasured(): void
    {
        $csrf = $this->logIn(...self::UIU);
        [, , $body] = $this->call('POST', 'api/sensor-keys.php', ['zone' => 'Room 301'], $csrf);
        $key = $body['data']['key'];
        $this->call('PATCH', 'api/sites.php?id=1', ['solar_kw' => 2], $csrf);
        $site = (string) $this->pdo()->query('SELECT name FROM sites WHERE id = 1')->fetchColumn();

        $post = fn (mixed $reading, string $k = ''): array => $this->call('POST', 'api/solar-readings.php', $reading, '',
            ($k ?: $key) === 'none' ? [] : ['Authorization' => 'Bearer ' . ($k ?: $key)]);
        self::assertSame(401, $post(['site' => $site, 'watts' => 100], 'none')[0], 'no key');
        self::assertSame(401, $post(['site' => $site, 'watts' => 100], 'esk_' . str_repeat('0', 64))[0], 'unknown key');
        self::assertSame(401, $post(['site' => 'Another place', 'watts' => 100])[0], 'not this key\'s site');
        self::assertSame(400, $post(['site' => $site, 'watts' => 6001])[0], 'over 3 x the size');
        self::assertSame(400, $post(['site' => $site, 'watts' => 'lots'])[0]);
        self::assertSame(400, $post(['site' => $site, 'watts' => 100, 'at' => 'yesterday'])[0]);
        self::assertSame(405, $this->call('GET', 'api/solar-readings.php')[0]);

        [$status, , $body] = $post(['site' => $site, 'watts' => 1500]);
        self::assertSame(200, $status, json_encode($body) ?: '');
        self::assertSame($site, $body['data']['site']);

        $now = $this->solarSite(1)['now'];
        self::assertSame('measured', $now['solar_basis']);
        self::assertEqualsWithDelta(1.5, $now['solar_kw'], 1e-9);
        self::assertSame(round(max(0.0, $now['load_kw'] - 1.5), 3), $now['grid_kw'], 'grid = load - solar, at least 0');
    }

    public function testTheYearlyReport(): void
    {
        self::assertSame(401, $this->call('GET', 'api/reports/yearly.php?year=2026')[0]);
        $this->logIn(self::OWNER, self::PASSWORD);
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            self::assertSame(405, $this->call($method, 'api/reports/yearly.php', [])[0], $method);
        }
        foreach (['1999', 'x', '2026-12', 'year[]=2026'] as $bad) {
            $query = str_contains($bad, '=') ? $bad : 'year=' . rawurlencode($bad);
            self::assertSame(400, $this->call('GET', "api/reports/yearly.php?$query")[0], $bad);
        }
        [$status, , $body] = $this->call('GET', 'api/reports/yearly.php?year=2026');
        self::assertSame(200, $status);
        self::assertCount(12, $body['data']['months']);
        self::assertSame('2026-01', $body['data']['months'][0]['month']);
        self::assertArrayHasKey('solar', $body['data']);
        [, , $monthly] = $this->call('GET', 'api/reports/monthly.php?month=2026-12');
        self::assertArrayHasKey('solar', $monthly['data']);
    }
}
