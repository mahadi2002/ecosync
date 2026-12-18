<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\SimulationRepository;
use App\Simulation\ScenarioLevels;
use App\Simulation\ScenarioLoader;

/**
 * SCRUM-89, the fallback side: with no scenario, no clock row or a scenario file that cannot
 * be read, the levels are null and the rules and dashboard use the live values instead.
 */
final class ScenarioLevelsFallbackTest extends DatabaseTestCase
{
    private const SEEDED_FILE = 'uiu-weekday.csv';
    private const MISSING_FILE = 'missing-for-test.csv';

    protected function setUp(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("DELETE FROM scenarios WHERE csv_path <> '" . self::SEEDED_FILE . "'");
        $pdo->exec('DELETE FROM sim_state');
        $pdo->exec(
            "INSERT INTO sim_state (id, scenario_id, sim_time, speed, running, last_tick_real)
             SELECT 1, id, '2026-12-21 00:00:00', 1, 0, NULL FROM scenarios WHERE csv_path = '" . self::SEEDED_FILE . "'"
        );
    }

    private function levels(): ScenarioLevels
    {
        return new ScenarioLevels(new SimulationRepository($this->pdo()), new ScenarioLoader(dirname(__DIR__, 2) . '/scenarios'));
    }

    /** Points the simulation at a scenario whose file does not exist. */
    private function useMissingFile(): void
    {
        $this->pdo()->exec("INSERT INTO scenarios (name, csv_path) VALUES ('Missing file', '" . self::MISSING_FILE . "')");
        $this->pdo()->exec(
            "UPDATE sim_state SET scenario_id = (SELECT id FROM scenarios WHERE csv_path = '" . self::MISSING_FILE . "') WHERE id = 1"
        );
    }

    public function testNowHasNoLevelsWhenTheSimulationHasNoScenario(): void
    {
        $this->pdo()->exec('UPDATE sim_state SET scenario_id = NULL WHERE id = 1');

        self::assertSame(['carbon' => null, 'solar' => null], $this->levels()->now());
    }

    public function testNowHasNoLevelsWhenThereIsNoClockRowAtAll(): void
    {
        $this->pdo()->exec('DELETE FROM sim_state');

        self::assertSame(['carbon' => null, 'solar' => null], $this->levels()->now());
    }

    public function testNowFallsBackToNoLevelsWhenTheScenarioFileIsMissing(): void
    {
        $this->useMissingFile();

        self::assertSame(['carbon' => null, 'solar' => null], $this->levels()->now());
    }

    public function testAtFallsBackToNoLevelsWhenTheScenarioFileIsMissing(): void
    {
        $this->useMissingFile();

        self::assertSame(['carbon' => null, 'solar' => null], $this->levels()->at('2026-12-21 18:00:00'));
    }

    public function testAtHasNoLevelsWithoutAScenario(): void
    {
        $this->pdo()->exec('UPDATE sim_state SET scenario_id = NULL WHERE id = 1');

        self::assertSame(['carbon' => null, 'solar' => null], $this->levels()->at('2026-12-21 18:00:00'));
    }

    public function testAtReadsTheScenarioValuesForTheGivenTime(): void
    {
        self::assertSame(['carbon' => 680, 'solar' => 0.0], $this->levels()->at('2026-12-21 18:00:00'));
    }

    public function testNowReadsTheScenarioValuesForTheCurrentSimulatedTime(): void
    {
        $this->pdo()->exec("UPDATE sim_state SET sim_time = '2026-12-21 17:30:00' WHERE id = 1");

        self::assertSame(680, $this->levels()->now()['carbon']);
    }
}
