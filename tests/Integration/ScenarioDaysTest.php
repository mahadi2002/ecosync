<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Services\SavingsCalculator;
use App\Simulation\NoRules;
use App\Simulation\RuleRunner;
use App\Simulation\ScenarioLoader;
use App\Simulation\ScenarioRow;
use App\Simulation\SimulationEngine;
use App\Simulation\SimulationEngineFactory;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SCRUM-82: the exam-week and holiday scenario days. Automates the ticket's check that the
 * files load once without errors and name only zones and devices that exist in the seed.
 */
final class ScenarioDaysTest extends DatabaseTestCase
{
    /** @var list<array<string, mixed>>|null device states as seeded */
    private static ?array $seedDevices = null;

    /** @return array<string, array{string, string}> */
    public static function days(): array
    {
        return [
            'exam week' => ['UIU exam week', 'uiu-exam-week.csv'],
            'holiday'   => ['UIU holiday', 'uiu-holiday.csv'],
        ];
    }

    /** @return list<ScenarioRow> */
    private static function load(string $file): array
    {
        return (new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'))->load($file);
    }

    #[DataProvider('days')]
    public function testDayLoadsAndEveryTargetExistsInTheSeed(string $name, string $file): void
    {
        $rows = self::load($file);
        $zones = $this->pdo()->query('SELECT name FROM zones')->fetchAll(\PDO::FETCH_COLUMN);
        $devices = $this->pdo()->query('SELECT name FROM devices')->fetchAll(\PDO::FETCH_COLUMN);

        self::assertGreaterThan(20, count($rows));
        self::assertSame(0, $rows[0]->minute);
        self::assertSame([], ScenarioLoader::unknownTargets($rows, $zones, $devices));
    }

    #[DataProvider('days')]
    public function testNoReadingIsAboveTheDeviceRating(string $name, string $file): void
    {
        $rated = $this->pdo()->query('SELECT name, rated_watt FROM devices')->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach (self::load($file) as $r) {
            if ($r->type === ScenarioRow::READING) {
                self::assertLessThanOrEqual((float) $rated[$r->target], $r->value, "line {$r->line}: {$r->target}");
            }
        }
    }

    #[DataProvider('days')]
    public function testDayIsSeededAndCanBePickedWithAReset(string $name, string $file): void
    {
        $id = (int) $this->pdo()->query(
            'SELECT id FROM scenarios WHERE csv_path = ' . $this->pdo()->quote($file)
        )->fetchColumn();
        self::assertGreaterThan(1, $id, 'the weekday keeps id 1');

        $state = $this->engine()->reset($id);
        self::assertSame($name, $state['scenario']['name']);
        $this->engine()->reset(1);
    }

    public function testWeekdayStaysTheDefaultScenario(): void
    {
        self::assertSame('uiu-weekday.csv', (string) $this->pdo()->query(
            'SELECT c.csv_path FROM sim_state s JOIN scenarios c ON c.id = s.scenario_id WHERE s.id = 1'
        )->fetchColumn());
    }

    public function testMigration008RunsTwiceOnAnUpToDateDatabase(): void
    {
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/009_scenario_days.sql');
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/009_scenario_days.sql');

        self::assertSame(3, (int) $this->pdo()->query('SELECT COUNT(*) FROM scenarios')->fetchColumn());
    }

    public function testExamWeekReplayPausesTheEvChargerAtTheEveningPeak(): void
    {
        $result = $this->replay('uiu-exam-week.csv', SimulationEngineFactory::rules($this->pdo()));

        self::assertSame('UIU exam week', $result['scenario']['name']);
        self::assertGreaterThan(0.0, $result['saved_kwh']);
        $ev = array_values(array_filter(
            $result['by_rule']['rules'],
            static fn (array $r): bool => $r['name'] === 'Pause EV chargers at high carbon'
        ));
        self::assertCount(1, $ev, 'high carbon from 18:00 while the charger runs 17:00 to 21:00');
        self::assertGreaterThan(0.0, $ev[0]['kwh']);
    }

    public function testHolidayBaselineIsTheAlwaysOnLoadPlusTheFacultyMorning(): void
    {
        $result = $this->replay('uiu-holiday.csv', new NoRules());

        // Server Rack and Network Switch held from row to row over 24 h: 27.85 + 3.44 kWh.
        // The Faculty Office adds at most 3 h of AC (1100 W) and lights (160 W), if they are ON.
        self::assertGreaterThanOrEqual(31.29 - 0.01, $result['baseline_kwh']);
        self::assertLessThanOrEqual(31.29 + 3.78 + 0.01, $result['baseline_kwh']);
    }

    /** @return array<string, mixed> the savings run for one scenario day, from the seeded device states */
    private function replay(string $file, RuleRunner $rules): array
    {
        $pdo = $this->pdo();
        self::$seedDevices ??= $pdo->query('SELECT id, state, override_until FROM devices ORDER BY id')->fetchAll();
        $restore = $pdo->prepare('UPDATE devices SET state = ?, override_until = ? WHERE id = ?');
        foreach (self::$seedDevices as $row) {
            $restore->execute([$row['state'], $row['override_until'], $row['id']]);
        }
        $id = (int) $pdo->query('SELECT id FROM scenarios WHERE csv_path = ' . $pdo->quote($file))->fetchColumn();
        $this->engine()->pause();
        $this->engine()->reset($id);
        try {
            return (new SavingsCalculator(
                new SimulationRepository($pdo),
                new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
                new SavingsRepository($pdo),
                new SettingsRepository($pdo),
                \App\Energy\Prices::create($pdo),
                $rules,
            ))->run();
        } finally {
            $this->engine()->reset(1);
        }
    }

    private function engine(): SimulationEngine
    {
        return new SimulationEngine(
            new SimulationRepository($this->pdo()),
            new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'),
            new NoRules(),
        );
    }
}
