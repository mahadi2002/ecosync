<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-007 over HTTP, per account: whose clock the pages show, who may move it, and what a tick or Reset reaches. */
final class TwoClocksApiTest extends HttpApiTestCase
{
    private const OWNER = ['owner@two-clocks.test', 'Clocks@Api2026'];
    private const NOBODY = ['new@two-clocks.test', 'Clocks@Api2026'];
    private const UIU = ['uiu@ecosync.local', 'EcoSync@2026'];

    private int $home;
    private int $lamp;

    protected function setUp(): void
    {
        self::setUpBeforeClass(); // the fresh seed: every test changes the places
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 08:15:00', running = 0, last_tick_real = NULL WHERE id = 1");
        $pdo->exec("UPDATE sim_state SET sim_time = NOW() - INTERVAL 2 MINUTE, started_at = NULL WHERE id = 2");
        $this->addUser(...self::OWNER);
        $this->addUser(...self::NOBODY);
        $pdo->exec("INSERT INTO sites (name, type, created_by) SELECT 'Lake home', 'HOME', id FROM users WHERE email = '" . self::OWNER[0] . "'");
        $this->home = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES ($this->home, 'Bedroom', '1', 'HOME_ROOM', REPEAT('h', 32))");
        $pdo->exec("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (LAST_INSERT_ID(), 'Lamp', 'LIGHTING', 100, 'ON')");
        $this->lamp = (int) $pdo->lastInsertId();
        $this->startServer();
    }

    private function uiuTime(): string
    {
        return (string) $this->pdo()->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
    }

    public function testAnOwnerOfAnotherPlaceSeesTheRealTimeAndMovesOnlyThat(): void
    {
        $csrf = $this->logIn(...self::OWNER);
        [$status, , $body] = $this->call('GET', 'api/simulation/control.php');
        self::assertSame([200, 'real', false, false, null, []], [$status, $body['data']['mode'], $body['data']['can_control'], $body['data']['also_real'], $body['data']['scenario'], $body['data']['occupancy']]);

        [$status, , $body] = $this->call('POST', 'api/simulation/tick.php', null, $csrf);
        self::assertSame([200, 'real'], [$status, $body['data']['mode']]);
        self::assertSame(date('Y-m-d'), substr($body['data']['sim_time'], 0, 10));
        self::assertSame('2026-12-21 08:15:00', $this->uiuTime());
        foreach (['play', 'pause', 'step', 'reset'] as $action) {
            self::assertSame(403, $this->call('POST', 'api/simulation/control.php', ['action' => $action], $csrf)[0], $action);
        }

        $dashboard = $this->call('GET', 'api/dashboard.php')[2]['data'];
        self::assertNotSame('scenario', $dashboard['kpis']['grid_carbon']['source'], "UIU's carbon curve is not this place's");
        self::assertGreaterThan(0, $dashboard['kpis']['today_carbon']['kwh']);
        self::assertSame('ESTIMATED', strtoupper($dashboard['zones'][0]['devices'][0]['energy_basis']));
        self::assertSame(date('o-\WW'), $this->call('GET', 'api/reports/weekly.php')[2]['data']['week'] ?? null);
        self::assertSame(date('Y-m-d'), $this->call('GET', 'api/schedules.php')[2]['data']['sun']['date']);

        $before = time();
        self::assertSame(200, $this->call('POST', 'api/devices/toggle.php?id=' . $this->lamp, ['state' => 'OFF'], $csrf)[0]);
        $until = strtotime((string) $this->pdo()->query("SELECT override_until FROM devices WHERE id = $this->lamp")->fetchColumn());
        self::assertEqualsWithDelta($before + 3600, $until, 130, 'an hour of the real time');
    }

    public function testAUserWithoutAPlaceGetsTheRealTimeToo(): void
    {
        $csrf = $this->logIn(...self::NOBODY);
        self::assertSame('real', $this->call('GET', 'api/simulation/control.php')[2]['data']['mode']);
        self::assertSame(200, $this->call('POST', 'api/simulation/tick.php', null, $csrf)[0]);
        self::assertSame('2026-12-21 08:15:00', $this->uiuTime());
    }

    public function testTheUiuAccountResetsOnlyItsOwnDay(): void
    {
        $csrf = $this->logIn(...self::UIU);
        self::assertSame(['simulation', true, false], array_values(array_intersect_key($this->call('GET', 'api/simulation/control.php')[2]['data'], ['mode' => 1, 'can_control' => 1, 'also_real' => 1])));
        $this->pdo()->exec("UPDATE devices SET override_until = '2099-01-01 00:00:00' WHERE id = $this->lamp");
        $this->pdo()->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($this->lamp, 5, '2026-12-21 08:00:00')");
        self::assertSame(200, $this->call('POST', 'api/simulation/control.php', ['action' => 'reset'], $csrf)[0]);
        self::assertSame('2026-12-21 00:00:00', $this->uiuTime());
        self::assertSame('2099-01-01 00:00:00', $this->pdo()->query("SELECT override_until FROM devices WHERE id = $this->lamp")->fetchColumn());
        self::assertSame(1, (int) $this->pdo()->query("SELECT COUNT(*) FROM energy_readings WHERE device_id = $this->lamp")->fetchColumn());
    }

    public function testAnOwnerOfBothSeesUiusClockAndIsToldAboutTheOther(): void
    {
        $this->pdo()->exec("UPDATE sites SET created_by = (SELECT id FROM users WHERE email = '" . self::UIU[0] . "') WHERE id = $this->home");
        $csrf = $this->logIn(...self::UIU);
        $state = $this->call('GET', 'api/simulation/control.php')[2]['data'];
        self::assertSame(['simulation', true], [$state['mode'], $state['also_real']]);
        self::assertSame('simulation', $this->call('POST', 'api/simulation/tick.php', null, $csrf)[2]['data']['mode']);
        self::assertSame(date('Y-m-d'), substr((string) $this->pdo()->query('SELECT sim_time FROM sim_state WHERE id = 2')->fetchColumn(), 0, 10));
        self::assertNotNull($this->pdo()->query('SELECT started_at FROM sim_state WHERE id = 2')->fetchColumn(), 'one tick moved both');
        $today = $this->call('GET', 'api/dashboard.php')[2]['data']['kpis']['today_carbon'];
        self::assertSame(date('Y-m-d'), $today['real_time']['day']);
    }

    public function testAccountManagersAndGuestsReachNeitherClock(): void
    {
        self::assertSame(401, $this->call('POST', 'api/simulation/tick.php')[0]);
        $csrf = $this->logIn('superadmin@ecosync.local', 'EcoSync@2026');
        self::assertSame(403, $this->call('POST', 'api/simulation/tick.php', null, $csrf)[0]);
        self::assertSame(403, $this->call('GET', 'api/simulation/control.php')[0]);
        self::assertNull($this->pdo()->query('SELECT started_at FROM sim_state WHERE id = 2')->fetchColumn());
    }
}
