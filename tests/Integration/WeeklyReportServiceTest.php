<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\AlertService;
use App\Energy\Prices;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\WeeklyReportRepository;
use App\Services\WeeklyReportService;

/** SCRUM-92: the weekly summary counts only the chosen ISO week (Monday 00:00 to Sunday 23:59:59). */
final class WeeklyReportServiceTest extends DatabaseTestCase
{
    private int $deviceId;
    private int $scenarioId;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        foreach (['energy_readings', 'alerts', 'savings_runs'] as $table) {
            $pdo->exec("DELETE FROM $table");
        }
        $pdo->exec("UPDATE settings SET setting_value = '0.55' WHERE setting_key = 'carbon_factor_kg_per_kwh'");
        $pdo->exec("UPDATE sim_state SET sim_time = '2026-12-23 09:00:00' WHERE id = 1");
        $this->deviceId = (int) $pdo->query('SELECT id FROM devices ORDER BY id LIMIT 1')->fetchColumn();
        $this->scenarioId = (int) $pdo->query('SELECT id FROM scenarios ORDER BY id LIMIT 1')->fetchColumn();
    }

    private function service(): WeeklyReportService
    {
        $pdo = $this->pdo();
        return new WeeklyReportService(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo), Prices::create($pdo));
    }

    private function reading(string $simTime, float $watts = 6000.0): void
    {
        $this->pdo()->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
            ->execute([$this->deviceId, $watts, $simTime]);
        $this->rollUpReadings();
    }

    private function savingsRun(string $createdAt, float $saved, ?string $byRule): void
    {
        $this->pdo()->prepare(
            'INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, by_rule, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$this->scenarioId, 10 + $saved, 10, round($saved * 0.55, 3), round($saved * 8, 2), $byRule, $createdAt]);
    }

    private function alert(string $type, ?string $simTime): void
    {
        $this->pdo()->prepare("INSERT INTO alerts (type, severity, message, sim_time) VALUES (?, 'WARNING', 'test', ?)")
            ->execute([$type, $simTime]);
    }

    private function seedTwoWeeks(): void
    {
        // The chosen week is 2026-W52 (Mon 21 Dec to Sun 27 Dec). 6000 W for one minute = 0.1 kWh.
        $this->reading('2026-12-20 23:59:59'); // Sunday before: out
        $this->reading('2026-12-21 00:00:00'); // Monday, first second: in
        $this->reading('2026-12-21 10:00:00');
        $this->reading('2026-12-23 10:00:00'); // Wednesday x3
        $this->reading('2026-12-23 10:01:00');
        $this->reading('2026-12-23 10:02:00');
        $this->reading('2026-12-27 23:59:59'); // Sunday, last second: in
        $this->reading('2026-12-28 00:00:00'); // next Monday: out
        $this->reading('2026-12-29 12:00:00', 30000.0);
    }

    public function testOnlyTheChosenWeekCounts(): void
    {
        $this->seedTwoWeeks();
        $r = $this->service()->report('2026-W52');

        self::assertSame('2026-W52', $r['week']);
        self::assertSame('2026-12-21', $r['start']);
        self::assertSame('2026-12-27', $r['end']);
        self::assertTrue($r['has_data']);
        self::assertEqualsWithDelta(0.6, $r['totals']['kwh'], 0.0005);
        self::assertEqualsWithDelta(0.33, $r['totals']['co2_kg'], 0.0005);
        self::assertEqualsWithDelta(0.6 * 11.32, $r['totals']['bdt'], 0.005);
        self::assertSame('BDT 11.32 per kWh, BDT 15.72 from 17:00 to 23:00 (class MT-5)', $r['price_note']);

    }

    public function testNextWeekHoldsItsOwnReadings(): void
    {
        $this->seedTwoWeeks();
        $next = $this->service()->report('2026-W53');
        self::assertEqualsWithDelta(0.6, $next['totals']['kwh'], 0.0005); // 6000 W (0.1) + 30000 W (0.5)
        $before = $this->service()->report('2026-W51');
        self::assertEqualsWithDelta(0.1, $before['totals']['kwh'], 0.0005);
    }

    public function testDaysAreZeroFilledAndBusiestDayIsFound(): void
    {
        $this->seedTwoWeeks();
        $r = $this->service()->report('2026-W52');

        self::assertCount(7, $r['days']);
        self::assertSame(
            ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27'],
            array_column($r['days'], 'date')
        );
        self::assertSame(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], array_column($r['days'], 'weekday'));
        $kwh = array_column($r['days'], 'kwh');
        self::assertEqualsWithDelta([0.2, 0.0, 0.3, 0.0, 0.0, 0.0, 0.1], $kwh, 0.0005);
        self::assertSame('2026-12-23', $r['busiest_day']['date']);
        self::assertEqualsWithDelta(0.3, $r['busiest_day']['kwh'], 0.0005);
    }

    public function testEmptyWeek(): void
    {
        $this->seedTwoWeeks();
        $r = $this->service()->report('2026-W10');
        self::assertFalse($r['has_data']);
        self::assertSame(0.0, $r['totals']['kwh']);
        self::assertCount(7, $r['days']);
        self::assertNull($r['busiest_day']);
        self::assertNull($r['savings']['latest']);
        self::assertSame(0, $r['alerts']['total']);
    }

    public function testSettingsDecideCo2AndMoney(): void
    {
        $this->seedTwoWeeks();
        $this->pdo()->exec("UPDATE settings SET setting_value = '0.5' WHERE setting_key = 'carbon_factor_kg_per_kwh'");
        $this->pdo()->exec("UPDATE settings SET setting_value = '10:01' WHERE setting_key = 'peak_start'");
        $r = $this->service()->report('2026-W52');
        self::assertEqualsWithDelta(0.3, $r['totals']['co2_kg'], 0.0005);
        // 0.4 kWh in the hour from 10:00, of which 59 of 60 minutes are in the peak now.
        self::assertEqualsWithDelta((0.2 + 0.4 / 60) * 11.32 + 0.4 * 59 / 60 * 15.72, $r['totals']['bdt'], 0.005);

        $this->pdo()->exec('DELETE FROM settings WHERE setting_key IN ("carbon_factor_kg_per_kwh", "peak_start")');
        $this->pdo()->exec("UPDATE tariffs SET off_peak_bdt = 8, peak_bdt = 8 WHERE place_type = 'CAMPUS'");
        $d = $this->service()->report('2026-W52');
        self::assertEqualsWithDelta(0.33, $d['totals']['co2_kg'], 0.0005); // default 0.55
        self::assertEqualsWithDelta(4.8, $d['totals']['bdt'], 0.005, 'the price is the one of the table');
        self::assertStringContainsString('BDT 8.00 per kWh', $d['price_note']);
        $this->pdo()->exec("UPDATE tariffs SET off_peak_bdt = 11.32, peak_bdt = 15.72 WHERE place_type = 'CAMPUS'");
        $this->pdo()->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('peak_start', '17:00'), ('carbon_factor_kg_per_kwh', '0.55')");
    }

    public function testLatestSavingsRunIsShownWhateverTheWeek(): void
    {
        $split = json_encode(['rules' => [['rule_id' => 3, 'name' => 'Lights off in empty zones', 'decisions' => 4, 'kwh' => 1.5, 'kg' => 0.825, 'bdt' => 12.0]], 'combined' => null]);
        $this->savingsRun('2026-12-10 08:00:00', 9.0, null);
        $this->savingsRun('2026-12-18 15:30:00', 1.5, $split); // the newest, outside the chosen week
        foreach (['2026-W52', '2026-W10', null] as $week) {
            $latest = $this->service()->report($week)['savings']['latest'];
            self::assertEqualsWithDelta(1.5, $latest['saved_kwh'], 0.0005);
            self::assertEqualsWithDelta(0.825, $latest['co2_saved_kg'], 0.0005);
            self::assertEqualsWithDelta(12.0, $latest['bdt_saved'], 0.005);
            self::assertSame('2026-12-18 15:30:00', $latest['created_at']);
            self::assertSame('Lights off in empty zones', $latest['by_rule']['rules'][0]['name']);
        }
    }

    public function testRunWithoutSplitAndNoRunAtAll(): void
    {
        self::assertNull($this->service()->report('2026-W52')['savings']['latest']);
        $this->savingsRun('2026-12-10 08:00:00', 2.0, null);
        self::assertNull($this->service()->report('2026-W52')['savings']['latest']['by_rule']);
    }

    public function testAlertCountsByType(): void
    {
        $this->alert('OVER_RATED', '2026-12-20 23:59:59'); // out
        $this->alert('OVER_RATED', '2026-12-21 00:00:00');
        $this->alert('OVER_RATED', '2026-12-22 10:00:00');
        $this->alert('EMPTY_ZONE', '2026-12-27 23:59:59');
        $this->alert('EMPTY_ZONE', '2026-12-28 00:00:00'); // out
        $this->alert('API_DOWN', null);                     // no sim time: never counted
        $r = $this->service()->report('2026-W52');

        self::assertSame(3, $r['alerts']['total']);
        self::assertSame(2, $r['alerts']['by_type']['OVER_RATED']);
        self::assertSame(1, $r['alerts']['by_type']['EMPTY_ZONE']);
        self::assertSame(0, $r['alerts']['by_type']['API_DOWN']);
        self::assertSame(['OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN'], array_keys($r['alerts']['by_type']));
    }

    public function testEveryKindOfAlertCounts(): void
    {
        foreach (['ANOMALY', 'SENSOR_SILENT', 'DEVICE_UNREACHABLE'] as $type) {
            $this->alert($type, '2026-12-22 10:00:00');
        }
        $alerts = $this->service()->report('2026-W52')['alerts'];
        self::assertSame(3, $alerts['total']);
        self::assertSame(1, $alerts['by_type']['ANOMALY']);
        foreach (['weekly.js', 'monthly.js'] as $page) { // the monthly report uses the same counts
            $names = (string) file_get_contents(__DIR__ . "/../../public/assets/js/$page");
            foreach (AlertService::TYPES as $type) {
                self::assertMatchesRegularExpression("/^  $type: '/m", $names, "$page has a name for it");
            }
        }
    }

    public function testNoWeekMeansTheSimulatedWeek(): void
    {
        $this->seedTwoWeeks();
        $r = $this->service()->report(null); // sim_time is Wed 23 Dec 2026
        self::assertSame('2026-W52', $r['week']);
        self::assertEqualsWithDelta(0.6, $r['totals']['kwh'], 0.0005);
    }

    public function testBadWeekIsRefusedBeforeAnyQuery(): void
    {
        $this->expectException(\App\Exceptions\ValidationException::class);
        $this->service()->report("2026-W05' OR 1=1 --");
    }
}
