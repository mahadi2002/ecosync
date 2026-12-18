<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Repositories\SimulationRepository;

/**
 * Grid carbon and solar set by the running scenario (SCRUM-89).
 *
 * A scenario can say "17:00,carbon,grid,680". From then on the rules and the dashboard use
 * 680 g/kWh instead of the live API value, so every rule fires at a known time in every demo,
 * with or without internet. Nothing is stored: the value is read from the scenario file at the
 * simulated time, so Reset (clock back to 00:00) clears it on its own.
 */
final class ScenarioLevels
{
    /** @var array<string, list<ScenarioRow>> rows per file, loaded once per request */
    private array $rows = [];

    public function __construct(
        private readonly SimulationRepository $repo,
        private readonly ScenarioLoader $loader,
    ) {
    }

    /**
     * Levels at $simTime (Y-m-d H:i:s) for the current scenario.
     *
     * @return array{carbon: int|null, solar: float|null}
     */
    public function at(string $simTime): array
    {
        $state = $this->repo->scenarioAndTime();
        return $this->levels($state['csv_path'] ?? null, $simTime);
    }

    /**
     * Levels at the current simulated time, plus that time (for the dashboard).
     *
     * @return array{carbon: int|null, solar: float|null}
     */
    public function now(): array
    {
        $state = $this->repo->scenarioAndTime();
        return $state === null ? self::none() : $this->levels($state['csv_path'], $state['sim_time']);
    }

    /** @return array{carbon: int|null, solar: float|null} */
    private function levels(?string $csvPath, string $simTime): array
    {
        if ($csvPath === null) {
            return self::none();
        }
        try {
            $this->rows[$csvPath] ??= $this->loader->load($csvPath);
        } catch (ScenarioException) {
            return self::none(); // a broken file is reported by the engine's tick; here fall back to the live values
        }
        return ScenarioLoader::levelsAt($this->rows[$csvPath], intdiv(SimulationEngine::secondOfDay($simTime), 60));
    }

    /** @return array{carbon: null, solar: null} */
    private static function none(): array
    {
        return ['carbon' => null, 'solar' => null];
    }
}
