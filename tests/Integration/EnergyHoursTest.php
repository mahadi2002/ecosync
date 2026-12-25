<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Energy\FlowDays;
use App\Models\User;
use App\Energy\Prices;
use App\Repositories\SensorRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\EnergyFlowService;
use App\Services\ReadingsCleanup;
use App\Services\SolarReportService;
use App\Services\SpaceScope;
use App\Services\WeeklyReportService;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * CALC-7, CALC-10: the hours the reports read always equal the minute readings, whoever writes them, and the
 * clean-up removes minutes without changing a report. CALC-2, CALC-9: a report's net bill and solar are the card's.
 */
final class EnergyHoursTest extends DatabaseTestCase
{
    private const DAY = '2026-12-21';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'device_energy_hours', 'site_energy_minutes', 'site_solar_readings', 'occupancy_log', 'device_state_log', 'alerts'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('UPDATE sites SET solar_kw = 30.00, battery_kwh = 15.00, exports_to_grid = 1 WHERE id = 1');
        SimulationEngineFactory::create($pdo, false)->reset(1);
    }

    private function assertHoursMatchTheReadings(string $when): void
    {
        self::assertSame(
            $this->pdo()->query("SELECT device_id, DATE_FORMAT(sim_time, '%Y-%m-%d %H:00:00') AS h, SUM(watts) AS w FROM energy_readings GROUP BY device_id, h ORDER BY device_id, h")->fetchAll(),
            $this->pdo()->query('SELECT device_id, hour_start AS h, watt_minutes AS w FROM device_energy_hours ORDER BY device_id, hour_start')->fetchAll(),
            $when
        );
    }

    private function hours(): int
    {
        return (int) $this->pdo()->query('SELECT COUNT(*) FROM device_energy_hours')->fetchColumn();
    }

    private function weekly(): WeeklyReportService
    {
        $pdo = $this->pdo();
        return new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo), Prices::create($pdo), FlowDays::create($pdo));
    }

    /** @return array<string, mixed> the card of site 1 for the simulated day so far */
    private function card(): array
    {
        $viewer = (new \App\Repositories\UserRepository($this->pdo()))->findByEmail('uiu@ecosync.local');
        self::assertInstanceOf(User::class, $viewer);
        $sites = EnergyFlowService::create($this->pdo())->today($viewer, SpaceScope::everything())['sites'];
        return array_column($sites, null, 'site_id')[1];
    }

    public function testThePlayedDayAResetAndAClockMovedBackKeepTheHoursRight(): void
    {
        $engine = SimulationEngineFactory::create($this->pdo(), false);
        $engine->step(95);
        self::assertGreaterThan(0, $this->hours());
        $this->assertHoursMatchTheReadings('after 95 minutes');
        $engine->step(240);
        $this->assertHoursMatchTheReadings('after 240 more, across hours');

        // Cut in the middle of an hour, as a live server's clock moved back does.
        (new SimulationRepository($this->pdo()))->clearDay(self::DAY . ' 03:20:00', self::DAY . ' 23:59:59');
        $this->assertHoursMatchTheReadings('after a cut at 03:20');
        self::assertSame(self::DAY . ' 03:00:00', $this->pdo()->query('SELECT MAX(hour_start) FROM device_energy_hours')->fetchColumn());

        $engine->reset(1);
        $this->assertHoursMatchTheReadings('after a reset');
    }

    public function testALateSensorReadingAndACorrectionReachTheReport(): void
    {
        $pdo = $this->pdo();
        SimulationEngineFactory::create($pdo, false)->step(130);
        $sensors = new SensorRepository($pdo, live: true);
        $device = (int) $pdo->query('SELECT device_id FROM energy_readings ORDER BY sim_time LIMIT 1')->fetchColumn();
        $before = $this->weekly()->report('2026-W52')['totals']['kwh'];
        $was = (float) $pdo->query("SELECT watts FROM energy_readings WHERE device_id = $device AND sim_time = '" . self::DAY . " 00:30:00'")->fetchColumn();

        $sensors->storeWatts($device, 6000.0, self::DAY . ' 00:30:00', self::DAY . ' 02:10:00'); // replaces a reading of two hours ago
        $this->assertHoursMatchTheReadings('a corrected minute');
        $sensors->storeWatts($device, 1200.0, self::DAY . ' 23:00:00', self::DAY . ' 23:00:10'); // an hour with no row yet
        $this->assertHoursMatchTheReadings('a first reading in an hour');
        self::assertEqualsWithDelta($before + (6000.0 - $was + 1200.0) / 60000, $this->weekly()->report('2026-W52')['totals']['kwh'], 0.0011);
    }

    public function testTheCleanUpKeepsEveryReportFigureAndNeverRemovesUiusSimulatedDay(): void
    {
        $pdo = $this->pdo();
        SimulationEngineFactory::create($pdo, false)->step(130);
        $count = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM energy_readings')->fetchColumn();
        $all = $count();
        $report = $this->weekly()->report('2026-W52');
        $clean = new ReadingsCleanup($pdo);
        $later = new DateTimeImmutable('2027-03-01 03:15:00');

        self::assertStringStartsWith('0 minute readings', $clean->run($later, false, '60'));
        self::assertSame($all, $count(), "in simulation mode UIU's simulated day stays (CR-007)");
        $clean->run(new DateTimeImmutable('2027-02-19 03:15:00'), true, '60'); // the day is 60 days old: kept
        self::assertSame($all, $count());

        // An hour that was never added up is added up before its minutes go.
        $pdo->exec("DELETE FROM device_energy_hours WHERE hour_start = '" . self::DAY . " 01:00:00'");
        self::assertStringStartsWith("$all minute readings", $clean->run($later, true, ''));
        self::assertSame(0, $count());
        self::assertSame(json_encode($report), json_encode($this->weekly()->report('2026-W52')), 'the report is the same without the minutes');

        foreach (['7', '0', '-1', 'x', '1.5'] as $bad) {
            try {
                $clean->run($later, true, $bad);
                self::fail("accepted $bad days");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheNetBillAndTheSolarPartAreTheCardsFigures(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("UPDATE devices SET state = 'ON', override_until = NULL");
        $pdo->exec('UPDATE sites SET battery_kwh = 150 WHERE id = 1'); // more than the spare sun of the day can fill
        $engine = SimulationEngineFactory::create($pdo, false);
        for ($i = 0; $i < 20; $i++) {
            $engine->step(60); // to 20:00: sun, battery, a grid top-up, the peak
        }
        $card = $this->card();
        self::assertGreaterThan(0, $card['totals']['battery_out_kwh']);
        self::assertGreaterThan(0, $card['totals']['battery_from_grid_kwh']);

        $flows = FlowDays::create($pdo);
        $day = $flows->days(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59')[1][self::DAY];
        self::assertSame($card['totals'], $day['totals'], 'the day added up in SQL is the card');
        self::assertSame($card['money'], $day['money']);

        $report = $this->weekly()->report('2026-W52');
        $net = $report['net'];
        self::assertSame($card['money']['net_bdt'], $net['bdt']);
        self::assertSame([$card['totals']['import_kwh'], $card['totals']['export_kwh'], 1, [], true],
            [$net['import_kwh'], $net['export_kwh'], $net['days_recorded'], $net['days_missing'], $net['solar']]);
        self::assertSame($card['money']['net_bdt'], $report['days'][0]['net_bdt']);
        self::assertNull($report['days'][1]['net_bdt'], 'a day with no energy has no bill');

        $solar = (new SolarReportService(new \App\Repositories\SolarRepository($pdo), $flows))->period(self::DAY . ' 00:00:00', self::DAY . ' 23:59:59', 0.55);
        $site = array_column($solar['sites'], null, 'site_id')[1];
        self::assertSame($card['totals']['solar_kwh'], $site['solar_kwh']);
        self::assertSame($card['totals']['on_site_kwh'], $site['grid_avoided_kwh']);
    }

    public function testFloorsAndRoomsAddUpToTheDevicesForThePrintedSummary(): void
    {
        SimulationEngineFactory::create($this->pdo(), false)->step(130);
        $report = $this->weekly()->report('2026-W52');
        foreach (['by_floor', 'by_room'] as $list) {
            self::assertSame(count($report['by_device']), array_sum(array_column($report[$list], 'devices')), $list);
            self::assertEqualsWithDelta($report['totals']['kwh'], array_sum(array_column($report[$list], 'kwh')), 0.0005 * count($report[$list]) + 0.0005, $list);
            $kwh = array_column($report[$list], 'kwh');
            $sorted = $kwh;
            rsort($sorted);
            self::assertSame($sorted, $kwh, "$list: biggest first");
        }
        self::assertGreaterThan(1, count($report['by_room']));
        self::assertSame(['kwh', 'place', 'floor', 'room', 'devices'], array_keys($report['by_room'][0]));
    }

    public function testADayWithNoFlowDataSaysSoAndAHomeWithoutSolarPaysTheSame(): void
    {
        $pdo = $this->pdo();
        SimulationEngineFactory::create($pdo, false)->step(130);
        // A second day with energy but no flow data.
        $device = (int) $pdo->query('SELECT device_id FROM energy_readings LIMIT 1')->fetchColumn();
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time) VALUES ($device, 6000, '2026-12-22 10:00:00')");
        $this->rollUpReadings();
        $report = $this->weekly()->report('2026-W52');
        self::assertSame(['2026-12-22'], $report['net']['days_missing']);
        self::assertSame(1, $report['net']['days_recorded']);
        self::assertNull($report['days'][1]['net_bdt']);
        self::assertEqualsWithDelta($report['days'][0]['net_bdt'] + 0.1 * 11.32, $report['net']['bdt'], 0.011, 'the day without flow data counts at the price of its hours');

        $pdo->exec('DELETE FROM site_energy_minutes');
        $none = $this->weekly()->report('2026-W52');
        self::assertNull($none['net']['bdt'], 'no day has flow data: no net bill');
        self::assertCount(2, $none['net']['days_missing']);

        $pdo->exec('UPDATE sites SET solar_kw = NULL, battery_kwh = NULL WHERE id = 1');
        $plain = $this->weekly()->report('2026-W52');
        self::assertFalse($plain['net']['solar']);
        self::assertSame([], $plain['net']['days_missing']);
        self::assertSame($plain['totals']['bdt'], $plain['net']['bdt']);
    }
}
