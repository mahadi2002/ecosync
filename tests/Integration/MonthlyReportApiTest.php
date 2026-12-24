<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-111: GET api/reports/monthly.php over HTTP, and the read-only appliance catalogue api/appliances.php. */
final class MonthlyReportApiTest extends HttpApiTestCase
{
    private const EMAIL = 'monthly-admin@test.local';
    private const PASSWORD = 'Monthly#Pass1';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs', 'login_attempts'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
        $device = (int) $pdo->query('SELECT id FROM devices ORDER BY id LIMIT 1')->fetchColumn();
        $insert = $pdo->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, 6000, ?)');
        $insert->execute([$device, '2026-12-02 10:00:00']);
        $insert->execute([$device, '2026-12-22 10:00:00']);
        $this->rollUpReadings();
        $this->addUser(self::EMAIL, self::PASSWORD);
        $this->startServer();
    }

    public function testLoggedOutIs401ForBoth(): void
    {
        self::assertSame(401, $this->call('GET', 'api/reports/monthly.php?month=2026-12')[0]);
        self::assertSame(401, $this->call('GET', 'api/appliances.php')[0]);
    }

    public function testOnlyGetIsAllowed(): void
    {
        $this->logIn(self::EMAIL, self::PASSWORD);
        foreach (['api/reports/monthly.php?month=2026-12', 'api/appliances.php'] as $path) {
            foreach (['POST', 'PUT', 'DELETE'] as $method) {
                [$status, $headers] = $this->call($method, $path, []);
                self::assertSame(405, $status, "$method $path");
                self::assertStringContainsString('Allow: GET', $headers);
            }
        }
    }

    public function testBadMonthIs400(): void
    {
        $this->logIn(self::EMAIL, self::PASSWORD);
        foreach (['2026-13', 'x', '2026-W52', rawurlencode("2026-12' OR '1'='1")] as $month) {
            [$status, , $body] = $this->call('GET', "api/reports/monthly.php?month=$month");
            self::assertSame(400, $status, $month);
            self::assertFalse($body['ok']);
        }
        self::assertSame(400, $this->call('GET', 'api/reports/monthly.php?month[]=2026-12')[0]);
    }

    public function testTheUiuAccountGetsItsMonthAndTheDefaultIsTheSimulatedMonth(): void
    {
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026'); // CR-002: the readings are of UIU devices
        [$status, , $body] = $this->call('GET', 'api/reports/monthly.php?month=2026-12');
        self::assertSame(200, $status);
        self::assertTrue($body['ok']);
        self::assertEqualsWithDelta(0.2, $body['data']['totals']['kwh'], 0.0005);
        self::assertCount(31, $body['data']['days']);
        self::assertSame('estimated', $body['data']['by_device'][0]['energy_basis']);

        [, , $default] = $this->call('GET', 'api/reports/monthly.php');
        self::assertSame('2026-12', $default['data']['month']); // sim_time is 21 Dec 2026
    }

    public function testTheCatalogueIsServedToAnyLoggedInUser(): void
    {
        $this->logIn(self::EMAIL, self::PASSWORD);
        [$status, $headers, $body] = $this->call('GET', 'api/appliances.php');
        self::assertSame(200, $status);
        self::assertStringContainsString('Cache-Control: no-store', $headers);
        self::assertGreaterThanOrEqual(25, count($body['data']['appliances']));
        $fridge = array_column($body['data']['appliances'], null, 'key')['refrigerator'];
        self::assertFalse($fridge['auto_off_safe']);
        self::assertSame(220, $body['data']['volts']);
    }
}
