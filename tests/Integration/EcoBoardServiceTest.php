<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\ClimateRepository;
use App\Repositories\DashboardRepository;
use App\Services\EcoBoardService;
use DateTimeImmutable;

/** SCRUM-39: the public Eco Board shows totals only and leaks nothing about zones, devices or users. */
final class EcoBoardServiceTest extends DatabaseTestCase
{
    private const KEYS = [
        'generated_at', 'active_load_kw', 'devices_on', 'devices_total', 'zones_occupied', 'zones_total', 'zones_counted',
        'carbon_intensity_g_per_kwh', 'saved_kwh', 'saved_co2_kg', 'saved_bdt', 'saved_price_note', 'held_back_kwh', 'leaderboard',
        'mode', 'building_time', 'load_now', 'load_today', 'saved_at', 'indoor_pm2_5', 'air', 'weather', 'carbon',
    ];

    private function board(): array
    {
        // The same board the public endpoint serves.
        return EcoBoardService::publicBoard($this->pdo())->build(new DateTimeImmutable('2026-12-17 10:00:00'));
    }

    protected function setUp(): void
    {
        $this->pdo()->exec('DELETE FROM savings_runs');
        $this->pdo()->exec('DELETE FROM external_cache');
        $this->pdo()->exec('UPDATE zones SET occupied = 0');
        // the rule tests can leave the seeded charger PAUSED; this test reads the seed state
        $this->pdo()->exec("UPDATE devices SET state = 'ON', override_until = NULL WHERE name = 'EV-Charger-1'");
        $this->pdo()->exec("DELETE FROM occupancy_log WHERE source = 'QR'");
        $this->pdo()->exec('DELETE FROM energy_readings');
        $this->pdo()->exec('DELETE FROM climate_readings');
    }

    /** The public board is the UIU building's: a private Space's rooms, devices and power never count. */
    public function testThePublicBoardCountsTheUiuBuildingOnly(): void
    {
        $pdo = $this->pdo();
        $before = EcoBoardService::publicBoard($pdo)->build(new DateTimeImmutable('2026-12-17 10:00:00'));
        $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role, status) VALUES ('Home Owner', ?, 'x', 'USER', 'ACTIVE')")
            ->execute(['home.owner.' . uniqid() . '@ecoboard.test']);
        $owner = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO sites (name, type, created_by) VALUES ('Private Flat', 'HOME', ?)")->execute([$owner]);
        $site = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO zones (site_id, name, floor, type, qr_token) VALUES (?, 'Private Room', '1', 'HOME_ROOM', ?)")
            ->execute([$site, bin2hex(random_bytes(16))]);
        $zone = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO devices (zone_id, name, category, rated_watt, state) VALUES (?, 'Private Heater', 'HVAC', 2000, 'ON')")->execute([$zone]);
        try {
            $after = EcoBoardService::publicBoard($pdo)->build(new DateTimeImmutable('2026-12-17 10:00:00'));
            self::assertSame([$before['zones_total'], $before['devices_total'], $before['devices_on'], $before['active_load_kw']],
                [$after['zones_total'], $after['devices_total'], $after['devices_on'], $after['active_load_kw']]);
        } finally {
            $pdo->exec("DELETE FROM devices WHERE zone_id = $zone");
            $pdo->exec("DELETE FROM zones WHERE id = $zone");
            $pdo->exec("DELETE FROM sites WHERE id = $site");
            $pdo->exec("DELETE FROM users WHERE id = $owner");
        }
    }

    public function testShapeHasExactlyTheAllowedKeys(): void
    {
        self::assertSame(self::KEYS, array_keys($this->board()));
    }

    public function testNumbersMatchSeedState(): void
    {
        $board = $this->board();
        self::assertSame('2026-12-17 10:00:00', $board['generated_at']);
        // Seed devices that are ON: 1500+240+2000+360+1200+160+150 W, plus EV-Charger-1 at 7000 W (rated).
        self::assertSame(12.61, $board['active_load_kw']);
        self::assertSame(8, $board['devices_on']);
        self::assertSame(13, $board['devices_total']);
        self::assertSame(0, $board['zones_occupied']);
        self::assertSame(5, $board['zones_total']);
        self::assertSame(0, $board['zones_counted'], 'no room has people data yet');
        $zone = (int) $this->pdo()->query('SELECT MIN(id) FROM zones WHERE site_id = 1')->fetchColumn();
        $this->pdo()->exec("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES ($zone, 1, 'SCENARIO', '2026-12-17 09:00:00'), ($zone, 0, 'SCENARIO', '2026-12-17 09:30:00')");
        self::assertSame(1, $this->board()['zones_counted'], 'one room, however often it is counted');
        $this->pdo()->exec("DELETE FROM occupancy_log WHERE zone_id = $zone AND sim_time LIKE '2026-12-17 09%'");
        self::assertNull($board['carbon_intensity_g_per_kwh']);
        self::assertNull($board['saved_kwh']);
        self::assertNull($board['saved_co2_kg']);
        self::assertNull($board['saved_bdt']);
        self::assertNull($board['saved_at']);
        self::assertSame('simulation', $board['mode']);
        self::assertSame([], $board['load_today']);
        self::assertNull($board['indoor_pm2_5']);
        foreach (['air', 'weather', 'carbon'] as $source) {
            self::assertSame('NO_DATA', $board[$source]['status'], $source);
        }
        // 12.61 kW with no room in use: the EV charger, two ACs, the always-on rack and switch, and lights
        self::assertSame([
            ['key' => 'ev', 'label' => 'EV charging', 'kw' => 7.0],
            ['key' => 'cooling', 'label' => 'Cooling and fans', 'kw' => 3.5],
            ['key' => 'always_on', 'label' => 'Always on (safety)', 'kw' => 1.35],
            ['key' => 'lighting', 'label' => 'Lighting', 'kw' => 0.76],
        ], $board['load_now']);
        self::assertSame($board['active_load_kw'], round(array_sum(array_column($board['load_now'], 'kw')), 2));
    }

    /** A charger that is ON in an empty bay draws what its last reading of the day says, not its label. */
    public function testTheLoadNowUsesTheLatestReadingOfTheDayElseTheRatedWatts(): void
    {
        $pdo = $this->pdo();
        $time = (string) $pdo->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        $day = substr($time, 0, 10);
        $pdo->exec("UPDATE sim_state SET sim_time = '$day 14:31:00' WHERE id = 1");
        try {
            $add = $pdo->prepare("INSERT INTO energy_readings (device_id, watts, sim_time) SELECT id, ?, ? FROM devices WHERE name = 'EV-Charger-1'");
            $add->execute([6800, "$day 13:00:00"]);
            $add->execute([0, "$day 14:00:00"]);
            $add->execute([6800, "$day 16:00:00"]); // later than the clock: does not count yet
            $board = $this->board();
            self::assertSame(5.61, $board['active_load_kw']);
            self::assertSame(8, $board['devices_on']);
            self::assertNotContains('ev', array_column($board['load_now'], 'key'));
            self::assertSame($board['active_load_kw'], round(array_sum(array_column($board['load_now'], 'kw')), 2));
        } finally {
            $pdo->prepare('UPDATE sim_state SET sim_time = ? WHERE id = 1')->execute([$time]);
        }
    }

    public function testTodaysLoadCurveIsAveragedPerQuarterHourUpToTheBuildingClock(): void
    {
        $clock = (string) $this->pdo()->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        $day = substr($clock, 0, 10);
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '$day 09:20:00' WHERE id = 1");
        $devices = $this->pdo()->query('SELECT id FROM devices ORDER BY id LIMIT 2')->fetchAll(\PDO::FETCH_COLUMN);
        $insert = $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)');
        // 09:00-09:14: two devices, 1000 W + 500 W every minute; 09:15-09:19: one device at 2000 W; 09:20 is "now" (left out)
        for ($m = 0; $m < 15; $m++) {
            $insert->execute([$devices[0], 1000, sprintf('%s 09:%02d:00', $day, $m)]);
            $insert->execute([$devices[1], 500, sprintf('%s 09:%02d:00', $day, $m)]);
        }
        for ($m = 15; $m <= 20; $m++) {
            $insert->execute([$devices[0], 2000, sprintf('%s 09:%02d:00', $day, $m)]);
        }
        $insert->execute([$devices[0], 900, "$day 08:59:00"]);
        $insert->execute([$devices[0], 900, date('Y-m-d', strtotime("$day -1 day")) . ' 09:00:00']);

        $board = $this->board();
        self::assertSame("$day 09:20:00", $board['building_time']);
        self::assertSame([['t' => '08:45', 'kw' => 0.9], ['t' => '09:00', 'kw' => 1.5], ['t' => '09:15', 'kw' => 2.0]], $board['load_today']);
    }

    public function testOutsideBlocksAndIndoorAirAreReported(): void
    {
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES
             ('AIR', '{\"time\": \"2026-12-17T10:00\", \"us_aqi\": 158, \"pm2_5\": 68.2, \"pm10\": 95.0}', '2026-12-17 09:57:00', 1),
             ('WEATHER', '{\"current\": {\"temperature_2m\": 21.5, \"cloud_cover\": 5, \"shortwave_radiation\": 380}, \"forecast\": []}', '2026-12-17 09:56:00', 1)"
        );
        $clock = (string) $this->pdo()->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        $this->pdo()->exec("INSERT INTO climate_readings (zone_id, metric, value, source, sim_time) VALUES
            (1, 'PM25', 20.0, 'SENSOR', '$clock'), (3, 'PM25', 31.0, 'SENSOR', '$clock'), (3, 'CO2', 900, 'SENSOR', '$clock')");

        $board = (new EcoBoardService(new DashboardRepository($this->pdo()), new ClimateRepository($this->pdo())))
            ->build(new DateTimeImmutable('2026-12-17 10:00:00'));
        self::assertSame('LIVE', $board['air']['status']);
        self::assertSame(158, $board['air']['us_aqi']);
        self::assertSame('unhealthy', $board['air']['category']['key']);
        self::assertSame(21.5, $board['weather']['temperature_c']);
        self::assertSame('NO_DATA', $board['carbon']['status']);
        self::assertSame(25.5, $board['indoor_pm2_5']);
    }

    public function testOccupiedZonesCarbonAndLatestRunAreReported(): void
    {
        $this->pdo()->exec('UPDATE zones SET occupied = 1 WHERE id IN (1, 3)');
        // With a sim_state row, occupancy is read from occupancy_log at the simulated time (SCRUM-24/65).
        $this->pdo()->exec(
            "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
             SELECT z.id, 1, 'QR', COALESCE((SELECT sim_time FROM sim_state WHERE id = 1), NOW())
             FROM zones z WHERE z.id IN (1, 3)"
        );
        $this->pdo()->exec(
            "INSERT INTO external_cache (source, payload, fetched_at, ok)
             VALUES ('CARBON', '{\"carbonIntensity\": 612.4, \"zone\": \"BD\"}', '2026-12-17 09:58:00', 1)"
        );
        $scenario = (int) $this->pdo()->query('SELECT id FROM scenarios ORDER BY id LIMIT 1')->fetchColumn();
        self::assertGreaterThan(0, $scenario);
        $this->pdo()->exec(
            "INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, created_at) VALUES
             ($scenario, 50, 45, 2.75, 40, '2026-12-16 09:00:00'),
             ($scenario, 60.5, 48.25, 6.7375, 98, '2026-12-17 09:00:00')"
        );

        $board = $this->board();
        self::assertSame(2, $board['zones_occupied']);
        self::assertSame(612, $board['carbon_intensity_g_per_kwh']);
        self::assertSame(12.25, $board['saved_kwh']);
        self::assertSame(6.74, $board['saved_co2_kg']);
        self::assertSame(98.0, $board['saved_bdt']);
        self::assertSame(\App\Services\SavingsCalculator::OLD_PRICE, $board['saved_price_note'], 'a run from before the price table says its old price');
        self::assertSame('2026-12-17 09:00:00', $board['saved_at']);
        self::assertSame(['status' => 'LIVE', 'fetched_at' => '2026-12-17 09:58:00', 'g_per_kwh' => 612, 'estimated' => null], $board['carbon']);
    }

    public function testNothingSensitiveInTheJson(): void
    {
        $this->pdo()->exec('UPDATE zones SET occupied = 1');
        $json = json_encode($this->board(), JSON_THROW_ON_ERROR);
        $tokens = $this->pdo()->query('SELECT qr_token FROM zones')->fetchAll(\PDO::FETCH_COLUMN);
        $secrets = [
            'qr_token', 'email', 'password_hash', 'password', 'token', 'user',
            'Room 301', 'AC-301', 'Server Rack',
            ...$this->pdo()->query('SELECT email FROM users')->fetchAll(\PDO::FETCH_COLUMN),
            ...$this->pdo()->query('SELECT password_hash FROM users')->fetchAll(\PDO::FETCH_COLUMN),
            ...$tokens,
        ];
        self::assertNotEmpty($tokens);
        foreach ($secrets as $secret) {
            self::assertStringNotContainsStringIgnoringCase((string) $secret, $json);
        }
    }
}
