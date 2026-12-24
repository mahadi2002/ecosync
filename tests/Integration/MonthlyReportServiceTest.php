<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ValidationException;
use App\Energy\Prices;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\MonthlyReportService;
use App\Services\WeeklyReportService;

/**
 * SCRUM-111: the monthly report counts only the chosen month, and its total is the sum of its days
 * and of its weeks. A week inside the month shows the same kWh as the weekly report.
 */
final class MonthlyReportServiceTest extends DatabaseTestCase
{
    private int $first;
    private int $second;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec('UPDATE devices SET sensor_seen_at = NULL');
        $pdo->exec("UPDATE settings SET setting_value = '0.55' WHERE setting_key = 'carbon_factor_kg_per_kwh'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-23 09:00:00' WHERE id = 1");
        $ids = $pdo->query('SELECT id FROM devices ORDER BY id LIMIT 2')->fetchAll(\PDO::FETCH_COLUMN);
        [$this->first, $this->second] = array_map('intval', $ids);
    }

    private function weekly(): WeeklyReportService
    {
        $pdo = $this->pdo();
        return new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo), Prices::create($pdo), live: true);
    }

    private function service(): MonthlyReportService
    {
        return new MonthlyReportService($this->weekly(), new SimulationRepository($this->pdo()));
    }

    private function reading(int $device, string $simTime, float $watts = 6000.0): void
    {
        $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
            ->execute([$device, $watts, $simTime]);
        $this->rollUpReadings();
    }

    /**
     * Every day of December 2026 gets 1 to 3 minutes at 6000 W (0.1 kWh each) on the first device and,
     * on even days, one minute at 3000 W (0.05 kWh) on the second. Plus one reading on each side.
     *
     * @return float the expected kWh for December
     */
    private function seedDecember(): float
    {
        $expected = 0.0;
        for ($d = 1; $d <= 31; $d++) {
            $date = sprintf('2026-12-%02d', $d);
            for ($m = 0; $m <= $d % 3; $m++) {
                $this->reading($this->first, sprintf('%s 10:%02d:00', $date, $m));
                $expected += 0.1;
            }
            if ($d % 2 === 0) {
                $this->reading($this->second, "$date 18:00:00", 3000.0);
                $expected += 0.05;
            }
        }
        $this->reading($this->first, '2026-11-30 23:59:59', 30000.0); // the day before: out
        $this->reading($this->first, '2027-01-01 00:00:00', 30000.0); // the day after: out
        return $expected;
    }

    public function testTotalsAreTheSumOfTheDaysAndOfTheWeeks(): void
    {
        $expected = $this->seedDecember();
        $r = $this->service()->report('2026-12');

        self::assertSame('2026-12', $r['month']);
        self::assertSame('2026-12-01', $r['start']);
        self::assertSame('2026-12-31', $r['end']);
        self::assertTrue($r['has_data']);
        self::assertCount(31, $r['days']);
        self::assertEqualsWithDelta($expected, $r['totals']['kwh'], 0.0005);
        self::assertEqualsWithDelta($r['totals']['kwh'], array_sum(array_column($r['days'], 'kwh')), 0.0005, 'sum of the days');
        self::assertEqualsWithDelta($r['totals']['kwh'], array_sum(array_column($r['weeks'], 'kwh')), 0.0005, 'sum of the weeks');
        self::assertEqualsWithDelta($r['totals']['co2_kg'], array_sum(array_column($r['weeks'], 'co2_kg')), 0.002);
        self::assertEqualsWithDelta($r['totals']['bdt'], array_sum(array_column($r['weeks'], 'bdt')), 0.02);
        self::assertEqualsWithDelta($expected * 0.55, $r['totals']['co2_kg'], 0.001);
        self::assertEqualsWithDelta($expected * 11.32 + 15 * 0.05 * (15.72 - 11.32), $r['totals']['bdt'], 0.005, 'the 15 readings at 18:00 are in the peak');
    }

    public function testWeeksAreClippedToTheMonthAndMatchTheWeeklyReport(): void
    {
        $this->seedDecember();
        $r = $this->service()->report('2026-12');

        // 1 Dec 2026 is a Tuesday and 31 Dec a Thursday; 2026 has an ISO week 53.
        self::assertSame(['2026-W49', '2026-W50', '2026-W51', '2026-W52', '2026-W53'], array_column($r['weeks'], 'week'));
        self::assertSame(['2026-12-01', '2026-12-06', 6], [$r['weeks'][0]['start'], $r['weeks'][0]['end'], $r['weeks'][0]['days']]);
        self::assertSame(['2026-12-28', '2026-12-31', 4], [$r['weeks'][4]['start'], $r['weeks'][4]['end'], $r['weeks'][4]['days']]);
        self::assertSame(31, array_sum(array_column($r['weeks'], 'days')));

        foreach (['2026-W50' => 1, '2026-W51' => 2, '2026-W52' => 3] as $week => $i) {
            $weekly = $this->weekly()->report($week);
            self::assertEqualsWithDelta($weekly['totals']['kwh'], $r['weeks'][$i]['kwh'], 0.0005, $week);
            self::assertSame($weekly['days'], array_slice($r['days'], ($i - 1) * 7 + 6, 7), "$week: the same days");
        }
    }

    public function testDaysHaveWeekdaysAndTheBusiestDayIsFound(): void
    {
        $this->seedDecember();
        $this->reading($this->first, '2026-12-16 12:00:00', 60000.0 / 2); // +0.5 kWh on Wednesday the 16th
        $r = $this->service()->report('2026-12');

        self::assertSame(['Tue', 'Wed', 'Thu'], array_column(array_slice($r['days'], 0, 3), 'weekday'));
        self::assertSame('2026-12-16', $r['busiest_day']['date']);
        self::assertSame('Wed', $r['busiest_day']['weekday']);
    }

    public function testEachDeviceIsMarkedMeasuredOrEstimated(): void
    {
        $expected = $this->seedDecember();
        $this->pdo()->prepare('UPDATE devices SET sensor_seen_at = ? WHERE id = ?')->execute(['2026-12-31 18:00:00', $this->second]);
        $r = $this->service()->report('2026-12');

        $byId = array_column($r['by_device'], null, 'device_id');
        self::assertSame('estimated', $byId[$this->first]['energy_basis'], 'no sensor: from rated watts');
        self::assertSame('measured', $byId[$this->second]['energy_basis'], 'its sensor reported in December');
        self::assertEqualsWithDelta(0.75, $byId[$this->second]['kwh'], 0.0005); // 15 even days x 0.05
        self::assertEqualsWithDelta(0.75, $r['energy_basis']['measured_kwh'], 0.0005);
        self::assertEqualsWithDelta($expected, $r['energy_basis']['measured_kwh'] + $r['energy_basis']['estimated_kwh'], 0.0005);
        self::assertSame($this->first, $r['by_device'][0]['device_id'], 'biggest first');
        self::assertArrayHasKey('watt_source', $r['by_device'][0]);

        $november = $this->service()->report('2026-11');
        self::assertSame([], array_filter(array_column($november['by_device'], 'energy_basis'), static fn (string $b): bool => $b === 'measured'));
    }

    public function testAnEmptyMonthAndALeapFebruary(): void
    {
        $this->seedDecember();
        $r = $this->service()->report('2028-02');
        self::assertFalse($r['has_data']);
        self::assertCount(29, $r['days']);
        self::assertSame('2028-02-29', $r['end']);
        self::assertSame(0.0, $r['totals']['kwh']);
        self::assertNull($r['busiest_day']);
        self::assertSame([], $r['by_device']);
        self::assertCount(28, $this->service()->report('2027-02')['days']);
    }

    public function testNoMonthMeansTheSimulatedMonth(): void
    {
        $expected = $this->seedDecember();
        $r = $this->service()->report(null); // sim_time is 23 Dec 2026
        self::assertSame('2026-12', $r['month']);
        self::assertEqualsWithDelta($expected, $r['totals']['kwh'], 0.0005);
        self::assertSame('2026-12', MonthlyReportService::monthOf(null, new \DateTimeImmutable('2026-12-05 10:00:00')));
        self::assertSame('2027-01', MonthlyReportService::monthOf('not a date', new \DateTimeImmutable('2027-01-05 10:00:00')));
    }

    public function testBadMonthsAreRefused(): void
    {
        foreach (['', '2026-13', '2026-00', '2026-1', '2019-12', '2101-01', "2026-12\n", '2026/12', "2026-12' OR 1=1 --"] as $month) {
            try {
                $this->service()->report($month);
                self::fail('accepted ' . json_encode($month));
            } catch (ValidationException $e) {
                self::assertStringContainsString('Month must look like', $e->getMessage());
            }
        }
    }
}
