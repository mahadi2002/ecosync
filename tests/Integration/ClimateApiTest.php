<?php
declare(strict_types=1);

namespace Tests\Integration;

/**
 * SCRUM-123 over HTTP: a zone sensor sends temperature, CO2 and PM2.5 through api/readings.php (an
 * out-of-range value is a 400), the dashboard shows them on the zone with the CO2 warning, and
 * api/comfort.php lists and saves thresholds for the site's creator or the Super Admin only.
 */
final class ClimateApiTest extends HttpApiTestCase
{
    private const ADMIN = 'admin@climate-api.test';
    private const PASSWORD = 'Climate@Api2026';
    private string $zoneKey = '';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['sensor_keys', 'login_attempts', 'climate_readings', 'zone_comfort'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("DELETE FROM occupancy_log WHERE source = 'SENSOR'");
        $pdo->exec('UPDATE zones SET sensor_seen_at = NULL');
        $this->addUser(self::ADMIN, self::PASSWORD);
        $this->startServer();
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $body] = $this->call('POST', 'api/sensor-keys.php', ['zone' => 'Room 301'], $csrf);
        $this->zoneKey = $body['data']['key'];
        $this->cookie = '';
    }

    /** @return array{int, string, array<string, mixed>} */
    private function post(array $body): array
    {
        return $this->call('POST', 'api/readings.php', $body, '', ['Authorization' => "Bearer {$this->zoneKey}"]);
    }

    public function testAZoneSensorSendsClimateAndABadValueIsRefused(): void
    {
        [$status, , $body] = $this->post(['zone' => 'Room 301', 'temperature_c' => 200]);
        self::assertSame(400, $status);
        self::assertStringContainsString('temperature_c must be a number from -20 to 60', (string) $body['error']);
        self::assertSame(400, $this->post(['zone' => 'Room 301', 'co2_ppm' => 50])[0]);
        self::assertSame(400, $this->post(['zone' => 'Room 301', 'pm25' => '12'])[0]);
        self::assertSame(400, $this->post(['zone' => 'Room 301'])[0], 'a zone reading needs a value');
        self::assertSame(0, (int) $this->pdo()->query('SELECT COUNT(*) FROM climate_readings')->fetchColumn(), 'nothing stored');

        $at = (new \DateTimeImmutable('-1 minute'))->format(DATE_ATOM);
        [$status] = $this->post(['zone' => 'Room 301', 'temperature_c' => 27.4, 'co2_ppm' => 1350, 'pm25' => 12.5, 'at' => $at]);
        self::assertSame(200, $status);
        $rows = $this->pdo()->query('SELECT metric, value, source FROM climate_readings ORDER BY metric')->fetchAll();
        self::assertSame([
            ['metric' => 'TEMPERATURE', 'value' => '27.4', 'source' => 'SENSOR'],
            ['metric' => 'CO2', 'value' => '1350.0', 'source' => 'SENSOR'],
            ['metric' => 'PM25', 'value' => '12.5', 'source' => 'SENSOR'],
        ], $rows);
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM occupancy_log WHERE source = 'SENSOR'")->fetchColumn(), 'no occupancy sent, none stored');

        // The dashboard shows them on Room 301 at the clock (the sensor wrote real time; put the clock there).
        $this->pdo()->exec("UPDATE sim_state SET sim_time = NOW() WHERE id = 1");
        $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $dash] = $this->call('GET', 'api/dashboard.php');
        $room = array_values(array_filter($dash['data']['zones'], static fn (array $z): bool => $z['name'] === 'Room 301'))[0];
        self::assertSame([27.4, 1350, 12.5, true, false], [
            $room['climate']['temperature_c'], $room['climate']['co2_ppm'], $room['climate']['pm25'],
            $room['climate']['co2_high'], $room['climate']['pm25_high'],
        ]);
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 00:00:00' WHERE id = 1");
    }

    public function testComfortThresholdsNeedTheOwner(): void
    {
        // assertEquals for the degrees: JSON sends 29.0 as 29.
        $csrf = $this->logIn(self::ADMIN, self::PASSWORD);
        [$status, , $list] = $this->call('GET', 'api/comfort.php');
        self::assertSame(200, $status);
        self::assertEquals(['hot_c' => 29.0, 'cold_c' => 18.0], $list['data']['defaults']);
        self::assertSame([], $list['data']['zones'], 'CR-002: another User sees no UIU room');
        $roomId = (int) $this->pdo()->query("SELECT id FROM zones WHERE name = 'Room 301'")->fetchColumn();
        self::assertSame(403, $this->call('PUT', "api/comfort.php?zone_id=$roomId", ['hot_c' => 27, 'cold_c' => 17], $csrf)[0]);

        $this->cookie = '';
        $csrf = $this->logIn('uiu@ecosync.local', 'EcoSync@2026');
        [, , $list] = $this->call('GET', 'api/comfort.php');
        $room = array_values(array_filter($list['data']['zones'], static fn (array $z): bool => $z['name'] === 'Room 301'))[0];
        self::assertEquals([true, false, 29.0, 18.0, true], [$room['can_manage'], $room['own'], $room['hot_c'], $room['cold_c'], $room['enabled']]);
        self::assertSame(403, $this->call('PUT', "api/comfort.php?zone_id={$room['id']}", ['hot_c' => 27, 'cold_c' => 17])[0], 'CSRF');
        [$status, , $saved] = $this->call('PUT', "api/comfort.php?zone_id={$room['id']}", ['hot_c' => 27.5, 'cold_c' => 17, 'enabled' => false], $csrf);
        self::assertSame(200, $status);
        self::assertEquals([true, 27.5, 17.0, false], [$saved['data']['own'], $saved['data']['hot_c'], $saved['data']['cold_c'], $saved['data']['enabled']]);
        foreach ([['hot_c' => 50, 'cold_c' => 17], ['hot_c' => 20, 'cold_c' => 19], ['hot_c' => 27, 'cold_c' => '17'], ['hot_c' => 27, 'cold_c' => 17, 'enabled' => 'no']] as $bad) {
            self::assertSame(400, $this->call('PUT', "api/comfort.php?zone_id={$room['id']}", $bad, $csrf)[0], json_encode($bad) ?: '');
        }
        self::assertSame(404, $this->call('PUT', 'api/comfort.php?zone_id=999999', ['hot_c' => 27, 'cold_c' => 17], $csrf)[0]);
    }
}
