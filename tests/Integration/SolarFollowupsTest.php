<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Energy\FlowDays;
use App\Exceptions\ValidationException;
use App\Repositories\DashboardRepository;
use App\Repositories\SensorRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Repositories\SolarRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\MonthlyReportService;
use App\Services\SensorService;
use App\Services\SolarReportService;
use App\Services\SolarService;
use App\Services\WeeklyReportService;
use App\Services\YearlyReportService;
use App\Simulation\SimulationEngineFactory;

/**
 * SCRUM-124 follow-ups: an hour partly covered by inverter readings is part measured, part
 * estimated; a reading's span is split across hours and months; stale weather is not saved as
 * sunlight; the inverter watts limit never exceeds the database's; the yearly header's rates.
 */
final class SolarFollowupsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs', 'site_solar_readings', 'solar_radiation_hours', 'external_cache', 'sensor_keys'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('UPDATE devices SET sensor_seen_at = NULL');
        $pdo->exec('UPDATE sites SET solar_kw = 2.00, battery_kwh = NULL WHERE id = 1');
        $pdo->exec("UPDATE settings SET setting_value = '0.55' WHERE setting_key = 'carbon_factor_kg_per_kwh'");
        $pdo->exec("UPDATE settings SET setting_value = '8' WHERE setting_key = 'tariff_bdt_per_kwh'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-23 09:00:00', scenario_id = (SELECT id FROM scenarios WHERE csv_path = 'uiu-weekday.csv') WHERE id = 1");
    }

    private function monthly(): MonthlyReportService
    {
        $pdo = $this->pdo();
        return new MonthlyReportService(
            new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo)),
            new SimulationRepository($pdo),
            new SolarReportService(new SolarRepository($pdo), FlowDays::create($pdo)),
        );
    }

    private function solarService(?bool $live = null): SolarService
    {
        $pdo = $this->pdo();
        return new SolarService(new SolarRepository($pdo), new SiteRepository($pdo), new SimulationRepository($pdo),
            new DashboardRepository($pdo), SimulationEngineFactory::levels($pdo), $live);
    }

    private function radiation(string $hour, float $wM2, int $minutes = 60): void
    {
        $this->pdo()->prepare("INSERT INTO solar_radiation_hours (hour_start, w_m2, minutes, source) VALUES (?, ?, ?, 'SCENARIO')")
            ->execute([$hour, $wM2, $minutes]);
    }

    private function inverter(string $at, float $watts): void
    {
        $this->pdo()->prepare('INSERT INTO site_solar_readings (site_id, watts, recorded_at) VALUES (1, ?, ?)')->execute([$watts, $at]);
    }

    public function testAnInverterEveryFifteenMinutesIsToppedUpWithTheEstimateForTheUncoveredMinutes(): void
    {
        $this->radiation('2026-05-02 10:00:00', 400.0); // 2 kW x 0.4 x 0.75 = 0.6 kWh for the whole hour
        foreach ([0, 15, 30, 45] as $minute) {          // 40 of 60 minutes covered at 1200 W: 0.8 kWh
            $this->inverter(sprintf('2026-05-02 10:%02d:00', $minute), 1200.0);
        }
        $site = $this->monthly()->report('2026-05')['solar']['sites'][0];
        self::assertEqualsWithDelta(0.8, $site['measured_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.2, $site['estimated_kwh'], 1e-9, '20 uncovered minutes of the 0.6 kWh estimate');
        self::assertEqualsWithDelta(1.0, $site['solar_kwh'], 1e-9);
        self::assertSame('mixed', $site['basis'], 'a partly covered hour makes the month mixed');
    }

    public function testAReadingAtFiveToTheHourIsSplitBetweenTheTwoHours(): void
    {
        $this->radiation('2026-05-02 10:00:00', 400.0);
        $this->radiation('2026-05-02 11:00:00', 400.0);
        $this->inverter('2026-05-02 10:55:00', 1200.0); // 5 minutes in each hour: 0.1 kWh each
        $site = $this->monthly()->report('2026-05')['solar']['sites'][0];
        self::assertEqualsWithDelta(0.2, $site['measured_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.55 + 0.55, $site['estimated_kwh'], 1e-9, 'each hour keeps 55 minutes of its estimate');
        self::assertEqualsWithDelta(1.3, $site['solar_kwh'], 1e-9);
    }

    public function testAReadingAcrossMidnightIsSplitBetweenMonthsAndTheYearStillAddsUp(): void
    {
        $this->pdo()->exec('UPDATE sites SET solar_kw = NULL WHERE id = 1');
        $this->inverter('2026-05-31 23:55:00', 1200.0);
        $may = $this->monthly()->report('2026-05')['solar']['sites'][0];
        $june = $this->monthly()->report('2026-06')['solar']['sites'][0];
        self::assertEqualsWithDelta(0.1, $may['measured_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.1, $june['measured_kwh'], 1e-9, 'the 5 minutes after midnight go to June');
        self::assertSame('measured', $june['basis']);

        $year = (new YearlyReportService($this->monthly(), new SimulationRepository($this->pdo())))->report('2026');
        self::assertEqualsWithDelta(0.2, $year['solar']['totals']['solar_kwh'], 1e-9);
        self::assertSame(8.0, $year['tariff_bdt_per_kwh'], 'every month uses 8 BDT');
        self::assertFalse($year['tariff_varies']);
        self::assertSame(0.55, $year['carbon_factor_kg_per_kwh']);
        self::assertFalse($year['carbon_factor_varies']);
    }

    public function testTheYearlyHeaderSaysVariesWhenTheMonthsDiffer(): void
    {
        self::assertSame([8.0, false], YearlyReportService::commonValue(array_fill(0, 12, 8)));
        self::assertSame([null, true], YearlyReportService::commonValue([8.0, 8.0, 9.5]));
        self::assertSame([null, true], YearlyReportService::commonValue([0.55, null]));
        self::assertSame([null, false], YearlyReportService::commonValue([null, null]));
    }

    /** @param array<string, mixed>|null $current */
    /**
     * The fetch time is counted back from $now on PHP's clock, not the database's NOW(): a run in the
     * first minute after midnight would otherwise fetch "1 minute ago" yesterday and fail the date check.
     */
    private function weather(string $fetchedAgo, int $ok, \DateTimeImmutable $now, ?array $current = null): void
    {
        $payload = json_encode(['current' => $current ?? ['temperature_2m' => 25, 'shortwave_radiation' => 450],
            'forecast' => [['hour' => '10:00', 'solar_w_m2' => 300]]]);
        $this->pdo()->exec('DELETE FROM external_cache');
        $this->pdo()->prepare("INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', ?, ?, ?)")
            ->execute([$payload, $now->modify("-$fetchedAgo")->format('Y-m-d H:i:s'), $ok]);
    }

    /** @return array<string, array{w_m2: float, minutes: int}> */
    private function savedHours(): array
    {
        return (new SolarRepository($this->pdo()))->radiationHours('2026-12-21 00:00:00', '2026-12-21 23:59:59');
    }

    public function testStaleOrFailedWeatherIsNotSavedAsTodaysSunlight(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 13:20:00', scenario_id = NULL WHERE id = 1");
        $this->radiation('2026-12-21 15:00:00', 500.0); // a later hour a reset should still remove

        // A fixed midday "now", so the run never straddles midnight.
        $now = new \DateTimeImmutable('today 12:00');
        $this->weather('2 hours', 1, $now);
        $this->solarService(true)->recordRadiation($now);
        self::assertSame([], $this->savedHours(), 'two hours old: nothing saved, and the later hour is gone');

        $this->weather('1 minute', 0, $now);
        $this->solarService(true)->recordRadiation($now);
        self::assertSame([], $this->savedHours(), 'the last fetch failed');

        $yesterday = $now->modify('-1 day')->format('Y-m-d\TH:i');
        $this->weather('1 minute', 1, $now, ['temperature_2m' => 25, 'shortwave_radiation' => 450, 'time' => $yesterday]);
        $this->solarService(false)->recordRadiation($now);
        self::assertSame([], $this->savedHours(), 'the answer is for another day');

        $this->weather('1 minute', 1, $now);
        $this->solarService(false)->recordRadiation($now);
        self::assertSame(['2026-12-21 13:00:00' => ['w_m2' => 450.0, 'minutes' => 21]], $this->savedHours(), 'fresh weather is saved');
    }

    public function testTheWattsLimitNeverExceedsTheDatabaseLimit(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('UPDATE sites SET solar_kw = 4000 WHERE id = 1'); // 3 x 4000 kW = 12 MW, over the 10 MW CHECK
        $zone = (int) $pdo->query('SELECT id FROM zones WHERE site_id = 1 ORDER BY id LIMIT 1')->fetchColumn();
        $key = 'esk_' . str_repeat('ab', 32);
        $pdo->prepare('INSERT INTO sensor_keys (zone_id, key_hash) VALUES (?, ?)')->execute([$zone, hash('sha256', $key)]);
        $site = (string) $pdo->query('SELECT name FROM sites WHERE id = 1')->fetchColumn();
        $sensors = new SensorService(new SensorRepository($pdo));
        $now = new \DateTimeImmutable();

        try {
            $this->solarService()->recordReading($sensors, "Bearer $key", ['site' => $site, 'watts' => 11_000_000], $now);
            self::fail('11 MW should be refused');
        } catch (ValidationException $e) {
            self::assertStringContainsString('10000000', $e->getMessage());
        }
        $stored = $this->solarService()->recordReading($sensors, "Bearer $key", ['site' => $site, 'watts' => 10_000_000], $now);
        self::assertSame($site, $stored['site']);
        self::assertSame(10_000_000.0, (float) $pdo->query('SELECT watts FROM site_solar_readings')->fetchColumn());
    }
}
