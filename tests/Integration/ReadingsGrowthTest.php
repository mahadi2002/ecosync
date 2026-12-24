<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Energy\FlowDays;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\SolarRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\MonthlyReportService;
use App\Services\ReadingsCleanup;
use App\Services\SolarReportService;
use App\Services\WeeklyReportService;
use App\Services\YearlyReportService;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;

/**
 * J3-3: the live clock removes finished minutes by itself, a little on every tick, and no report changes: weekly,
 * monthly, yearly, net bill and solar are the same to the last digit.
 */
final class ReadingsGrowthTest extends DatabaseTestCase
{
    private const DAYS = 20; // 2026-12-21 to 2027-01-09: two years, two months, three weeks

    private function playTwentyDays(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'device_energy_hours', 'meter_readings', 'site_energy_minutes', 'site_solar_readings', 'solar_radiation_hours', 'occupancy_log', 'device_state_log', 'alerts'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('UPDATE sites SET solar_kw = 30.00, battery_kwh = 15.00, exports_to_grid = 1 WHERE id = 1');
        $engine = SimulationEngineFactory::create($pdo, false);
        $engine->reset(1);
        for ($hour = 0; $hour < 24; $hour++) {
            $engine->step(60);
        }
        // Every hour of sun, so that the solar part is not empty.
        for ($hour = 6; $hour < 18; $hour++) {
            $pdo->exec("INSERT INTO solar_radiation_hours (hour_start, w_m2, minutes, source) VALUES ('2026-12-21 " . sprintf('%02d', $hour) . ":00:00', " . (100 * min($hour - 5, 18 - $hour)) . ", 60, 'API') ON DUPLICATE KEY UPDATE w_m2 = VALUES(w_m2), minutes = 60");
        }
        foreach (['energy_readings' => 'sim_time', 'device_energy_hours' => 'hour_start', 'site_energy_minutes' => 'minute_at', 'solar_radiation_hours' => 'hour_start'] as $table => $time) {
            $columns = array_diff($pdo->query("SHOW COLUMNS FROM $table")->fetchAll(\PDO::FETCH_COLUMN), ['id', $time]);
            $list = implode(', ', $columns);
            for ($day = 1; $day < self::DAYS; $day++) {
                // Every third day has no flow data, so that its net bill and its solar come from the hours.
                if ($table !== 'site_energy_minutes' || $day % 3 !== 0) {
                    $pdo->exec("INSERT INTO $table ($time, $list) SELECT $time + INTERVAL $day DAY, $list FROM $table WHERE $time < '2026-12-22'");
                }
            }
        }
    }

    private function reports(): string
    {
        $pdo = $this->pdo();
        $flows = FlowDays::create($pdo);
        $weekly = new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo), \App\Energy\Prices::create($pdo), $flows, live: true);
        $monthly = new MonthlyReportService($weekly, new SimulationRepository($pdo), new SolarReportService(new SolarRepository($pdo), $flows));
        $yearly = new YearlyReportService($monthly, new SimulationRepository($pdo));
        $all = [];
        foreach (['2026-W52', '2026-W53', '2027-W01'] as $week) {
            $all[$week] = $weekly->report($week);
        }
        foreach (['2026-12', '2027-01'] as $month) {
            $all[$month] = $monthly->report($month);
        }
        foreach (['2026', '2027'] as $year) {
            $all[$year] = $yearly->report($year);
        }
        self::assertGreaterThan(0, $all['2026-W52']['totals']['kwh']);
        self::assertGreaterThan(0, $all['2026-W52']['net']['import_kwh']);
        self::assertGreaterThan(0, $all['2026-12']['solar']['totals']['solar_kwh']);
        self::assertGreaterThan(0, $all['2027']['solar']['totals']['solar_kwh']);
        return json_encode($all, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
    }

    private function rows(string $where = '1'): int
    {
        return (int) $this->pdo()->query("SELECT COUNT(*) FROM energy_readings WHERE $where")->fetchColumn();
    }

    public function testTheTicksRemoveFinishedMinutesAndEveryReportStaysTheSame(): void
    {
        $this->playTwentyDays();
        $before = $this->reports();
        $all = $this->rows();
        $kept = $this->rows("sim_time >= '2027-01-01'");
        $now = new DateTimeImmutable('2027-01-09 12:00:00');
        $clean = new ReadingsCleanup($this->pdo());

        $clean->afterTick($now, false);
        self::assertSame($all, $this->rows(), 'a simulated day is not cleaned by the real clock');

        self::assertGreaterThan(0, $clean->afterTick($now, true, ''));
        self::assertSame("2026-12-21 0" . ReadingsCleanup::HOURS_PER_TICK . ':00:00', $this->pdo()->query('SELECT MIN(sim_time) FROM energy_readings')->fetchColumn(), 'a tick does a small part');
        self::assertSame($before, $this->reports(), 'half-way through');

        for ($tick = 0; $tick < 500 && $clean->afterTick($now, true, '') > 0; $tick++);
        self::assertSame([$kept, $kept], [$this->rows(), $this->rows("sim_time >= '2027-01-01'")], 'the last 8 days stay, for the alerts');
        self::assertLessThan($all / 2, $kept);
        self::assertSame($before, $this->reports());
    }

    public function testReadingsOfRealMetersAreRemovedInBothModesAfterTheirTime(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM meter_readings');
        $device = (int) $pdo->query('SELECT MIN(id) FROM devices')->fetchColumn();
        $pdo->exec("INSERT INTO meter_readings (device_id, minute_at, watts) VALUES ($device, '2026-10-01 10:00:00', 5), ($device, '2027-01-09 11:59:00', 6)");
        (new ReadingsCleanup($pdo))->afterTick(new DateTimeImmutable('2027-01-09 12:00:00'), false);
        self::assertSame(['2027-01-09 11:59:00'], $pdo->query('SELECT minute_at FROM meter_readings')->fetchAll(\PDO::FETCH_COLUMN));
    }
}
