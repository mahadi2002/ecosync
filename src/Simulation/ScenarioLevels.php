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

    /**
     * The running scenario's solar curve as a forecast for its whole day, one value per hour (the
     * level at the start of each hour), plus the simulated time (SCRUM-85). Null when the scenario
     * sets no solar values, so the dashboard uses the weather API's forecast instead.
     *
     * @return array{sim_time: string, forecast: list<array{hour: string, solar_w_m2: float}>}|null
     */
    public function solarForecast(): ?array
    {
        $state = $this->repo->scenarioAndTime();
        if ($state === null || $state['csv_path'] === null) {
            return null;
        }
        try {
            $rows = $this->rows[$state['csv_path']] ??= $this->loader->load($state['csv_path']);
        } catch (ScenarioException) {
            return null;
        }
        $forecast = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $forecast[] = ['hour' => sprintf('%02d:00', $hour), 'solar_w_m2' => ScenarioLoader::levelsAt($rows, $hour * 60)['solar']];
        }
        if (array_filter($forecast, static fn (array $f): bool => $f['solar_w_m2'] !== null) === []) {
            return null;
        }
        return [
            'sim_time' => $state['sim_time'],
            'forecast' => array_map(static fn (array $f): array => ['hour' => $f['hour'], 'solar_w_m2' => $f['solar_w_m2'] ?? 0.0], $forecast),
        ];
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
