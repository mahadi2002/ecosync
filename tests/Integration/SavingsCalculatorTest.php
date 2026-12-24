<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Exceptions\ConflictException;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\DashboardService;
use App\Services\SavingsCalculator;
use App\Simulation\NoRules;
use App\Simulation\RuleRunner;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use DateTimeImmutable;
use PDO;

/** SCRUM-36 (FR-16): baseline vs automated replay of the seeded UIU weekday scenario. */
final class SavingsCalculatorTest extends DatabaseTestCase
{
    /** @var list<array<string, mixed>>|null device states as seeded */
    private static ?array $seedDevices = null;

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['id']]);
        }
        $pdo->exec('DELETE FROM savings_runs');
        $this->engine()->pause();
        $this->engine()->reset();
    }

    private function engine(): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
        );
    }

    private function calculator(RuleRunner $rules): SavingsCalculator
    {
        $pdo = $this->pdo();
        return new SavingsCalculator(
            new SimulationRepository($pdo),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new SavingsRepository($pdo),
            new SettingsRepository($pdo),
            \App\Energy\Prices::create($pdo),
            $rules,
        );
    }

    /** A stand-in for the RuleEngine: switches AC-301 off at 15:30, when Room 301 is empty. */
    private function acOffAtHalfPastThree(): RuleRunner
    {
        $pdo = $this->pdo();
        $id = (int) $pdo->query("SELECT id FROM devices WHERE name = 'AC-301'")->fetchColumn();
        return new class (new DeviceStateRepository($pdo), $id) implements RuleRunner {
            public function __construct(private readonly DeviceStateRepository $devices, private readonly int $id)
            {
            }

            public function run(DateTimeImmutable $simTime): array
            {
                if ($simTime->format('H:i:s') < '15:30:00') {
                    return [];
                }
                $switched = $this->devices->changeState($this->id, 'ON', 'OFF', 'RULE', null, null, false);
                return $switched ? [['device' => 'AC-301', 'action' => 'OFF']] : [];
            }
        };
    }

    private function otherConnection(): PDO
    {
        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('TEST_DB_HOST'), getenv('TEST_DB_PORT'), getenv('TEST_DB_NAME')),
            (string) getenv('TEST_DB_USER'),
            (string) getenv('TEST_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $sql): array
    {
        return $this->pdo()->query($sql)->fetchAll();
    }

    public function testARuleThatSwitchesOffSavesEnergyAndTheRunIsStored(): void
    {
        $result = $this->calculator($this->acOffAtHalfPastThree())->run();

        // AC-301 draws 1500 W from 14:00; off from 15:30 to 24:00 saves 8.5 h x 1.5 kW.
        self::assertLessThan($result['baseline_kwh'], $result['automated_kwh']);
        self::assertEqualsWithDelta(12.75, $result['saved_kwh'], 0.0005);
        // CO2 at the weekday's grid carbon of each hour: 15:30-17:00 at 0.55, 17:00-20:00 at 0.68, 20:00-24:00 at 0.56
        self::assertEqualsWithDelta(1.5 * 1.5 * 0.55 + 3 * 1.5 * 0.68 + 4 * 1.5 * 0.56, $result['co2_saved_kg'], 0.001);
        self::assertTrue($result['carbon_by_time']);
        // Money at the campus price of each hour: 15:30-17:00 and 23:00-24:00 off-peak, 17:00-23:00 peak.
        self::assertEqualsWithDelta(2.5 * 1.5 * 11.32 + 6 * 1.5 * 15.72, $result['bdt_saved'], 0.005);
        self::assertSame('BDT 11.32 per kWh, BDT 15.72 from 17:00 to 23:00 (class MT-5)', $result['price_note']);
        self::assertTrue($result['automation_available']);
        self::assertSame(1, $result['rule_decisions']);
        self::assertSame('UIU weekday', $result['scenario']['name']);

        $stored = $this->rows('SELECT * FROM savings_runs');
        self::assertCount(1, $stored);
        self::assertSame($result['id'], (int) $stored[0]['id']);
        self::assertEqualsWithDelta($result['baseline_kwh'], (float) $stored[0]['baseline_kwh'], 0.0005);
        self::assertEqualsWithDelta($result['automated_kwh'], (float) $stored[0]['automated_kwh'], 0.0005);
        self::assertEqualsWithDelta(7.658, (float) $stored[0]['co2_saved_kg'], 0.0011);
        self::assertSame('183.93', (string) $stored[0]['bdt_saved']);
        self::assertSame($result['price_note'], $stored[0]['price_note']);
    }

    public function testTheRealRulesSavingIsSplitPerRuleAndStored(): void
    {
        $calculator = $this->calculator(SimulationEngineFactory::rules($this->pdo()));
        $result = $calculator->run();
        $split = $result['by_rule'];

        self::assertNotEmpty($split['rules']);
        foreach ($split['rules'] as $row) {
            self::assertGreaterThan(0, $row['decisions'], "{$row['name']} is listed only because it acted");
        }
        $byName = array_column($split['rules'], null, 'name');
        // SCRUM-90: a comfort rule (5, 6, 7) gives back part of a saving rule's saving, so its effect is
        // netted into that saving rule: the EV restarts at 20:00, the ACs go back to 24 C, lights come on.
        self::assertEqualsWithDelta(20.4, $byName['Pause EV chargers at high carbon']['kwh'], 0.001, '17:00-20:00 at 6800 W');
        self::assertEqualsWithDelta(20.4 * 0.68, $byName['Pause EV chargers at high carbon']['kg'], 0.001, 'all of it at 680 g/kWh');
        self::assertEqualsWithDelta(8.4, $byName['Lights off in empty zones']['kwh'], 0.001);
        self::assertGreaterThan(0.0, $byName['Raise AC setpoint at high carbon']['kwh']);
        foreach (['Lights on when a zone fills', 'Resume EV chargers when carbon is normal', 'Restore AC setpoint when carbon is normal'] as $comfort) {
            self::assertGreaterThan(0, $byName[$comfort]['decisions'], $comfort);
            self::assertSame(0.0, (float) $byName[$comfort]['kwh'], $comfort);
        }
        self::assertNull($split['combined'], 'every device has one saving rule');

        $parts = array_sum(array_column($split['rules'], 'kwh')) + ($split['combined']['kwh'] ?? 0.0);
        self::assertEqualsWithDelta($result['saved_kwh'] + $result['held_back']['kwh'], $parts, 0.01, 'the rows add up to the total');
        self::assertSame(0, (int) $this->pdo()->query("SELECT COUNT(*) FROM device_state_log WHERE source = 'RULE'")->fetchColumn(),
            'the replay\'s rule log is still put back');

        self::assertSame($split, $calculator->history()['latest']['by_rule'], 'stored and read back the same');
    }

    /** CALC-13: the comparison says how many devices the day has readings for, counted, not a fixed text. */
    public function testTheComparisonSaysHowManyDevicesItsDayCounts(): void
    {
        $pdo = $this->pdo();
        $calculator = $this->calculator(new NoRules());
        $total = (int) $pdo->query('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1')->fetchColumn();
        $expected = [];
        foreach ($calculator->scenarioDays() as $day) {
            $named = [];
            foreach (file(dirname(__DIR__, 2) . '/scenarios/' . $day['file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $cells = explode(',', $line);
                if ($cells[1] === 'reading') {
                    $named[$cells[2]] = $pdo->quote($cells[2]);
                }
            }
            $known = (int) $pdo->query('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = 1 AND d.name IN (' . implode(',', $named) . ')')->fetchColumn();
            $expected[$day['name']] = ['devices' => $known, 'total' => $total];
            self::assertSame($expected[$day['name']], $day['coverage'], $day['name']);
        }
        self::assertGreaterThan($expected['UIU holiday']['devices'], $expected['UIU weekday']['devices']);

        self::assertSame($expected['UIU weekday'], $calculator->run()['coverage']);
        self::assertSame($expected['UIU holiday'], $calculator->whatIf('uiu-holiday.csv')['coverage']);
        $history = $calculator->history();
        self::assertSame($expected['UIU weekday'], $history['latest']['coverage']);
        self::assertSame(['name' => 'UIU weekday', 'coverage' => $expected['UIU weekday']], $history['day']);

        $counted = $pdo->prepare('DELETE FROM devices WHERE name = ?');
        $pdo->beginTransaction();
        $counted->execute(['AC-301']);
        self::assertSame($expected['UIU weekday']['devices'] - 1, $calculator->coverage('uiu-weekday.csv')['devices'], 'a removed device is not counted');
        $pdo->rollBack();
    }

    public function testARunStoredBeforeTheSplitHasNoSplit(): void
    {
        $pdo = $this->pdo();
        $scenario = (int) $pdo->query('SELECT id FROM scenarios LIMIT 1')->fetchColumn();
        $pdo->prepare('INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved) VALUES (?, 10, 8, 1.1, 16)')
            ->execute([$scenario]);

        self::assertNull($this->calculator(new NoRules())->history()['latest']['by_rule']);
    }

    public function testTheBaselineCountsEveryScenarioReadingWithAllDevicesOn(): void
    {
        $result = $this->calculator(new NoRules())->run();

        // Hand total of uiu-weekday.csv, each reading held until the device's next one or midnight.
        $wattHours = 1150 * 6 + 1120 * 3.5 + 1180 * 2.5 + 1210 * 8 + 1160 * 3.5 + 1140 * 0.5 // Server Rack
            + 140 * 12 + 150 * 8 + 140 * 4                                                 // Network Switch
            + 1450 * 5.5 + 1500 * 10                                                       // AC-301
            + 240 * 15.5 + 290 * 15.5                                                      // Lights-301, Projector-301
            + 1900 * 5.5 + 1950 * 1 + 2250 * 1 + 1980 * 8                                  // AC-Lab4
            + 360 * 15.5 + 4100 * 3 + 600 * 2.5 + 4300 * 3 + 650 * 7                       // Lights-Lab4, PCs-Lab4
            + 1150 * 9.5 + 1100 * 5.5 + 160 * 15                                           // AC-Faculty, Lights-Faculty
            + 1480 * (12 + 1 / 6) + 240 * (12 + 1 / 6)                                     // AC-302, Lights-302 from 11:50
            + 6800 * 5;                                                                    // EV-Charger-1, 16:00-21:00
        self::assertEqualsWithDelta($wattHours / 1000, $result['baseline_kwh'], 0.0005);
    }

    public function testWithoutRulesNothingIsSavedAndAutomationIsReportedMissing(): void
    {
        $calculator = $this->calculator(new NoRules());
        $result = $calculator->run();

        self::assertFalse($result['automation_available']);
        self::assertGreaterThan(0.0, $result['baseline_kwh']);
        self::assertSame($result['baseline_kwh'], $result['automated_kwh']);
        self::assertSame(0.0, $result['co2_saved_kg']);
        self::assertSame(0.0, $result['bdt_saved']);

        $history = $calculator->history();
        self::assertFalse($history['automation_available']);
        self::assertSame($result['id'], $history['latest']['id']);
        self::assertCount(1, $history['runs']);
    }

    public function testDeviceStatesClockAndTheDaysDataArePutBack(): void
    {
        $pdo = $this->pdo();
        $engine = $this->engine();
        $engine->step(240);
        $engine->step(240);
        $engine->step(75); // 09:15, readings and occupancy of the morning stored
        $engine->setSpeed(10);
        $pdo->exec("UPDATE devices SET state = 'OFF', override_until = '2026-12-17 11:00:00' WHERE name = 'AC-Lab4'");
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE name = 'Lights-301'");

        $devicesBefore = $this->rows('SELECT id, state, override_until FROM devices ORDER BY id');
        $clockBefore = $this->rows('SELECT scenario_id, sim_time, speed, running, last_tick_real FROM sim_state');
        $readingsBefore = $this->rows('SELECT device_id, watts, sim_time FROM energy_readings ORDER BY sim_time, device_id');
        $occupancyBefore = $this->rows("SELECT zone_id, occupied, sim_time FROM occupancy_log WHERE source = 'SCENARIO' ORDER BY sim_time, zone_id");
        $logBefore = $this->rows('SELECT id FROM device_state_log ORDER BY id');
        self::assertNotEmpty($readingsBefore);
        self::assertNotEmpty($occupancyBefore);

        $this->calculator($this->acOffAtHalfPastThree())->run();

        self::assertSame($devicesBefore, $this->rows('SELECT id, state, override_until FROM devices ORDER BY id'));
        self::assertSame($clockBefore, $this->rows('SELECT scenario_id, sim_time, speed, running, last_tick_real FROM sim_state'));
        self::assertSame($readingsBefore, $this->rows('SELECT device_id, watts, sim_time FROM energy_readings ORDER BY sim_time, device_id'));
        self::assertSame($occupancyBefore, $this->rows("SELECT zone_id, occupied, sim_time FROM occupancy_log WHERE source = 'SCENARIO' ORDER BY sim_time, zone_id"));
        self::assertSame($logBefore, $this->rows('SELECT id FROM device_state_log ORDER BY id'), 'rule rows of the replay are removed');

        $state = $engine->state();
        self::assertSame('2026-12-21 09:15:00', $state['sim_time']);
        self::assertFalse($state['running']);
    }

    /** CALC-6, A-7: the replay runs on a private copy, so every other account sees the building as it is. */
    public function testAnotherConnectionSeesNothingOfTheReplay(): void
    {
        $pdo = $this->pdo();
        $this->engine()->step(240);
        $pdo->exec("UPDATE devices SET state = 'OFF' WHERE name IN ('AC-Lab4', 'Lights-301')");
        $other = $this->otherConnection();
        // one fingerprint per table: the rows themselves would fill the memory over 96 steps
        $look = static fn (): array => array_map(static fn (string $sql): string => md5(serialize($other->query($sql)->fetchAll(PDO::FETCH_ASSOC))), [
            'devices' => 'SELECT * FROM devices ORDER BY id',
            'sim_state' => 'SELECT * FROM sim_state',
            'energy_readings' => 'SELECT * FROM energy_readings ORDER BY id',
            'occupancy_log' => 'SELECT * FROM occupancy_log ORDER BY id',
            'climate_readings' => 'SELECT * FROM climate_readings ORDER BY id',
            'device_state_log' => 'SELECT * FROM device_state_log ORDER BY id',
        ]);
        $before = $look();
        $seen = [];
        $rules = new class ($this->acOffAtHalfPastThree(), static function () use (&$seen, $look, $pdo): void {
            $seen[] = [$look(), (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE state = 'OFF'")->fetchColumn()];
        }) implements RuleRunner {
            public function __construct(private readonly RuleRunner $inner, private readonly \Closure $eachStep)
            {
            }

            public function run(DateTimeImmutable $simTime): array
            {
                $decisions = $this->inner->run($simTime);
                ($this->eachStep)();
                return $decisions;
            }
        };

        $this->calculator($rules)->run();

        self::assertCount(96, $seen, 'looked at after each step of the replay with rules');
        self::assertSame(0, $seen[0][1], 'the replay itself starts with every device ON');
        self::assertSame(1, $seen[95][1], 'and its rule switches the AC off');
        foreach ($seen as $step => [$tables, $_]) {
            self::assertSame($before, $tables, "step $step");
        }
        self::assertSame($before, $look(), 'the same rows, with the same ids, after the run');
        self::assertSame(2, (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE state = 'OFF' AND name IN ('AC-Lab4', 'Lights-301')")->fetchColumn(), 'this connection is back on the real tables');
    }

    public function testAFailedReplayLeavesNothingBehind(): void
    {
        $pdo = $this->pdo();
        $this->engine()->step(60);
        $before = $this->rows('SELECT id, state FROM devices ORDER BY id');
        $rules = new class implements RuleRunner {
            public function run(DateTimeImmutable $simTime): array
            {
                throw new \RuntimeException('a rule failed');
            }
        };
        try {
            $this->calculator($rules)->run();
            self::fail('Expected the failure to reach the caller');
        } catch (\RuntimeException $e) {
            self::assertSame('a rule failed', $e->getMessage());
        }
        self::assertSame($before, $this->rows('SELECT id, state FROM devices ORDER BY id'));
        self::assertSame('2026-12-21 01:00:00', $pdo->query('SELECT sim_time FROM sim_state')->fetchColumn());
        self::assertTrue((new SavingsRepository($this->otherConnection()))->acquireLock(), 'the lock is free again');
    }

    public function testRefusesWhileTheSimulationPlays(): void
    {
        $this->engine()->play();
        try {
            $this->calculator(new NoRules())->run();
            self::fail('Expected a 409');
        } catch (ConflictException $e) {
            self::assertSame(409, $e->status);
        } finally {
            $this->engine()->pause();
        }
        self::assertSame([], $this->rows('SELECT id FROM savings_runs'));
    }

    public function testRefusesWhileAnotherRunHoldsTheLock(): void
    {
        $other = $this->otherConnection();
        self::assertTrue((new SavingsRepository($other))->acquireLock());
        try {
            $this->expectException(ConflictException::class);
            $this->calculator(new NoRules())->run();
        } finally {
            (new SavingsRepository($other))->releaseLock();
        }
    }

    public function testTheDashboardCardShowsTheLatestRun(): void
    {
        $result = $this->calculator($this->acOffAtHalfPastThree())->run();

        $dashboard = new DashboardService(new DashboardRepository($this->pdo()), new SettingsRepository($this->pdo()));
        $saved = $dashboard->build(new DateTimeImmutable())['kpis']['carbon_saved'];

        self::assertSame(round($result['co2_saved_kg'], 2), $saved['kg']);
        self::assertSame($result['created_at'], $saved['run_at']);
    }
}
