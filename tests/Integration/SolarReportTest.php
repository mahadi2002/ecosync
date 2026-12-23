<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Energy\FlowDays;
use App\Repositories\DashboardRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SiteRepository;
use App\Repositories\SolarRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\MonthlyReportService;
use App\Services\SolarReportService;
use App\Services\SolarService;
use App\Services\WeeklyReportService;
use App\Services\YearlyReportService;
use App\Simulation\SimulationEngineFactory;

/**
 * SCRUM-124: rooftop solar in the monthly report (estimated from the saved radiation, measured from
 * an inverter), the yearly report whose totals are the sums of its monthly reports, and the
 * radiation history the dashboard saves for the estimate.
 */
final class SolarReportTest extends DatabaseTestCase
{
    private int $device;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs', 'site_solar_readings', 'solar_radiation_hours', 'external_cache'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('DELETE FROM sites WHERE id > 1');
        $pdo->exec('UPDATE devices SET sensor_seen_at = NULL');
        $pdo->exec('UPDATE sites SET solar_kw = 2.00, battery_kwh = NULL WHERE id = 1');
        $pdo->exec("UPDATE settings SET setting_value = '0.55' WHERE setting_key = 'carbon_factor_kg_per_kwh'");
        $pdo->exec("UPDATE settings SET setting_value = '8' WHERE setting_key = 'tariff_bdt_per_kwh'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-23 09:00:00', scenario_id = (SELECT id FROM scenarios WHERE csv_path = 'uiu-weekday.csv') WHERE id = 1");
        $this->device = (int) $pdo->query('SELECT id FROM devices ORDER BY id LIMIT 1')->fetchColumn();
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

    private function radiation(string $hour, float $wM2, int $minutes = 60): void
    {
        $this->pdo()->prepare("INSERT INTO solar_radiation_hours (hour_start, w_m2, minutes, source) VALUES (?, ?, ?, 'SCENARIO')")
            ->execute([$hour, $wM2, $minutes]);
    }

    /** One reading a minute for $minutes minutes from $start at $watts on the first device (kWh = watts x minutes / 60000). */
    private function load(string $start, int $minutes, float $watts): void
    {
        $insert = $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)');
        $t = new \DateTimeImmutable($start);
        for ($i = 0; $i < $minutes; $i++) {
            $insert->execute([$this->device, $watts, $t->modify("+$i minutes")->format('Y-m-d H:i:s')]);
        }
        $this->rollUpReadings();
    }

    private function inverter(string $at, float $watts): void
    {
        $this->pdo()->prepare('INSERT INTO site_solar_readings (site_id, watts, recorded_at) VALUES (1, ?, ?)')->execute([$watts, $at]);
    }

    public function testTheMonthEstimatesSolarFromTheRadiationAndCountsOnlyWhatTheSiteUsed(): void
    {
        $this->radiation('2026-03-10 12:00:00', 600.0);       // 2 kW x 0.6 x 0.75 = 0.9 kWh
        $this->radiation('2026-03-10 13:00:00', 600.0, 30);   // half an hour: 0.45 kWh
        $this->radiation('2026-04-01 12:00:00', 800.0);       // another month
        $this->load('2026-03-10 12:00:00', 60, 600.0);        // 0.6 kWh used in the sunny hour
        $this->load('2026-03-10 20:00:00', 30, 1200.0);       // 0.6 kWh at night, from the grid

        $solar = $this->monthly()->report('2026-03')['solar'];
        self::assertSame(0.75, $solar['performance_ratio']);
        self::assertCount(1, $solar['sites']);
        $site = $solar['sites'][0];
        self::assertSame(1, $site['site_id']);
        self::assertSame(2.0, $site['solar_kw']);
        self::assertEqualsWithDelta(1.35, $site['solar_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.6, $site['grid_avoided_kwh'], 1e-9);
        self::assertEqualsWithDelta(4.8, $site['bdt_saved'], 1e-9, 'at the report tariff, 8 BDT per kWh');
        self::assertEqualsWithDelta(0.33, $site['co2_avoided_kg'], 1e-9, 'at the report carbon factor, 0.55 kg per kWh');
        self::assertSame('estimated', $site['basis']);
        self::assertEqualsWithDelta(1.35, $site['estimated_kwh'], 1e-9);
        self::assertSame(0.0, $site['measured_kwh']);
        self::assertEquals($solar['totals'], array_intersect_key($site, $solar['totals']));
    }

    public function testABatteryAddsTheEveningUseOfTheSurplus(): void
    {
        $this->pdo()->exec('UPDATE sites SET battery_kwh = 0.2 WHERE id = 1');
        $this->radiation('2026-03-10 12:00:00', 600.0);
        $this->load('2026-03-10 12:00:00', 60, 600.0);
        $this->load('2026-03-10 20:00:00', 30, 1200.0);
        // The Energy flow card's battery: 0.1 kWh of the surplus goes in (0.5C), the grid fills the rest before the peak, and the
        // peak hour takes 0.1 kWh out, 0.1 / 0.1895 of it solar. So 0.6 used directly + 0.0528.
        self::assertEqualsWithDelta(0.653, $this->monthly()->report('2026-03')['solar']['sites'][0]['grid_avoided_kwh'], 1e-9);
    }

    public function testInverterReadingsReplaceTheEstimateForTheirHour(): void
    {
        $this->radiation('2026-05-02 10:00:00', 400.0); // estimated 0.6 kWh, replaced by the readings below
        $this->radiation('2026-05-02 11:00:00', 400.0); // estimated 0.6 kWh
        foreach (range(0, 50, 10) as $minute) {         // 6 readings, 10 minutes each, at 1500 W: 1.5 kWh
            $this->inverter(sprintf('2026-05-02 10:%02d:00', $minute), 1500.0);
        }
        $site = $this->monthly()->report('2026-05')['solar']['sites'][0];
        self::assertEqualsWithDelta(1.5, $site['measured_kwh'], 1e-9);
        self::assertEqualsWithDelta(0.6, $site['estimated_kwh'], 1e-9);
        self::assertEqualsWithDelta(2.1, $site['solar_kwh'], 1e-9);
        self::assertSame('mixed', $site['basis']);
    }

    public function testASiteWithoutASizeCountsOnlyWhatItsInverterMeasured(): void
    {
        $this->pdo()->exec('UPDATE sites SET solar_kw = NULL WHERE id = 1');
        $this->radiation('2026-05-02 10:00:00', 400.0);
        self::assertSame([], $this->monthly()->report('2026-05')['solar']['sites'], 'no size and no readings: not listed');

        $this->inverter('2026-05-02 10:00:00', 600.0);
        $site = $this->monthly()->report('2026-05')['solar']['sites'][0];
        self::assertSame('measured', $site['basis']);
        self::assertEqualsWithDelta(0.1, $site['solar_kwh'], 1e-9);
    }

    public function testYearlyTotalsAreTheSumsOfTheMonthlyReports(): void
    {
        $this->pdo()->exec('UPDATE sites SET battery_kwh = 1.0 WHERE id = 1');
        foreach (['2026-01-15', '2026-03-10', '2026-07-04', '2026-12-31'] as $i => $day) {
            $this->radiation("$day 11:00:00", 300.0 + 100 * $i);
            $this->radiation("$day 12:00:00", 650.0, 40);
            $this->load("$day 11:30:00", 45 + 10 * $i, 900.0);
            $this->load("$day 19:00:00", 20, 1500.0);
        }
        $this->inverter('2026-07-04 13:00:00', 2000.0);
        $this->radiation('2027-01-01 12:00:00', 900.0); // next year: not counted
        $this->load('2025-12-31 23:00:00', 30, 2000.0);  // last year: not counted

        $monthly = $this->monthly();
        $year = (new YearlyReportService($monthly, new SimulationRepository($this->pdo())))->report('2026');
        self::assertSame('2026', $year['year']);
        self::assertCount(12, $year['months']);

        $energy = ['kwh' => 0.0, 'co2_kg' => 0.0, 'bdt' => 0.0];
        $solar = ['solar_kwh' => 0.0, 'grid_avoided_kwh' => 0.0, 'bdt_saved' => 0.0, 'co2_avoided_kg' => 0.0, 'measured_kwh' => 0.0, 'estimated_kwh' => 0.0];
        foreach (range(1, 12) as $i => $m) {
            $month = $monthly->report(sprintf('2026-%02d', $m));
            self::assertSame($month['totals']['kwh'], $year['months'][$i]['kwh'], "month $m");
            foreach ($energy as $key => $sum) {
                $energy[$key] = $sum + $month['totals'][$key];
            }
            foreach ($solar as $key => $sum) {
                $solar[$key] = $sum + $month['solar']['totals'][$key];
            }
        }
        foreach ($energy as $key => $sum) {
            self::assertEqualsWithDelta($sum, $year['totals'][$key], 1e-9, $key);
        }
        foreach ($solar as $key => $sum) {
            self::assertEqualsWithDelta($sum, $year['solar']['totals'][$key], 1e-9, "solar $key");
            self::assertEqualsWithDelta($sum, $year['solar']['sites'][0][$key], 1e-9, "site $key");
        }
        self::assertGreaterThan(0, $year['solar']['totals']['solar_kwh']);
        self::assertGreaterThan(0, $year['totals']['kwh']);
        self::assertSame('mixed', $year['solar']['totals']['basis']);
    }

    public function testABadYearIsRefused(): void
    {
        $service = new YearlyReportService($this->monthly(), new SimulationRepository($this->pdo()));
        self::assertSame('2026', $service->report(null)['year'], 'the year of the simulated day');
        foreach (['1999', '2101', '26', 'x', "2026\n"] as $bad) {
            try {
                $service->report($bad);
                self::fail("accepted $bad");
            } catch (\App\Exceptions\ValidationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    private function solarService(bool $live = false): SolarService
    {
        $pdo = $this->pdo();
        return new SolarService(new SolarRepository($pdo), new SiteRepository($pdo), new SimulationRepository($pdo),
            new DashboardRepository($pdo), SimulationEngineFactory::levels($pdo), $live);
    }

    public function testAScenarioSavesItsSolarCurveUpToTheClockAndAResetRemovesTheLaterHours(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 11:30:00' WHERE id = 1");
        $this->solarService()->recordRadiation(new \DateTimeImmutable());
        $rows = (new SolarRepository($pdo))->radiationHours('2026-12-21 00:00:00', '2026-12-21 23:59:59');
        self::assertCount(12, $rows, 'hours 00 to 11');
        self::assertSame(['w_m2' => 620.0, 'minutes' => 31], $rows['2026-12-21 11:00:00'], 'the weekday scenario sets 620 W/m2 from 11:00');
        self::assertSame(['w_m2' => 420.0, 'minutes' => 60], $rows['2026-12-21 10:00:00']);

        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 09:10:00' WHERE id = 1");
        $this->solarService()->recordRadiation(new \DateTimeImmutable());
        $rows = (new SolarRepository($pdo))->radiationHours('2026-12-21 00:00:00', '2026-12-21 23:59:59');
        self::assertCount(10, $rows);
        self::assertSame(11, $rows['2026-12-21 09:00:00']['minutes']);
    }

    public function testWithoutAScenarioTheWeatherApiValueIsSavedForTheCurrentHour(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-21 13:20:00', scenario_id = NULL WHERE id = 1");
        $payload = json_encode(['current' => ['temperature_2m' => 25, 'cloud_cover' => 10, 'shortwave_radiation' => 450],
            'forecast' => [['hour' => '10:00', 'solar_w_m2' => 300], ['hour' => '12:00', 'solar_w_m2' => 500]]]);
        $pdo->prepare("INSERT INTO external_cache (source, payload, fetched_at, ok) VALUES ('WEATHER', ?, NOW(), 1)")->execute([$payload]);

        $this->solarService(false)->recordRadiation(new \DateTimeImmutable());
        $rows = (new SolarRepository($pdo))->radiationHours('2026-12-21 00:00:00', '2026-12-21 23:59:59');
        self::assertSame(['2026-12-21 13:00:00' => ['w_m2' => 450.0, 'minutes' => 21]], $rows);

        $this->solarService(true)->recordRadiation(new \DateTimeImmutable());
        $rows = (new SolarRepository($pdo))->radiationHours('2026-12-21 00:00:00', '2026-12-21 23:59:59');
        self::assertSame(['2026-12-21 10:00:00', '2026-12-21 12:00:00', '2026-12-21 13:00:00'], array_keys($rows), 'live mode: the earlier hours of the forecast too');

        [$value, $source] = $this->solarService()->radiationNow();
        self::assertSame([450.0, 'api'], [$value, $source]);
    }
}
