<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Simulation\EnergyIntegrator;
use App\Simulation\NoRules;
use App\Simulation\RuleRunner;
use App\Simulation\ScenarioLoader;
use App\Simulation\SimulationEngine;
use App\Simulation\StateTrackingRunner;
use Throwable;

/**
 * Savings report (FR-16, SCRUM-36): replays the scenario day twice, once with
 * automation off (baseline, NoRules) and once with the rules on, and compares
 * kWh, kg CO2 and BDT. Each run is stored in savings_runs.
 *
 * A run, while the simulation is paused:
 * 1. saves the device states and overrides, the day's readings and scenario occupancy,
 *    and the clock;
 * 2. for each replay: every device ON with no override, reset to 00:00, step through the
 *    day in 15-minute steps (the rules run after each step), then integrate the readings;
 * 3. puts everything from step 1 back, including the clock, even if a replay failed.
 *
 * Both replays start with every device ON so that they start the same, whatever the last
 * demo or manual switch left behind. That is "nobody switches anything off", which is
 * what automation off means; the scenario's readings decide how much each device draws.
 */
final class SavingsCalculator
{
    public const STEP_MINUTES = 15;
    public const DEFAULT_CARBON_FACTOR = 0.55;
    public const DEFAULT_TARIFF = 8.0;

    private readonly SimulationEngine $baselineEngine;
    private readonly SimulationEngine $automatedEngine;
    private readonly StateTrackingRunner $baselineRunner;
    private readonly StateTrackingRunner $automatedRunner;

    public function __construct(
        private readonly SimulationRepository $simulation,
        ScenarioLoader $loader,
        private readonly SavingsRepository $savings,
        private readonly SettingsRepository $settings,
        RuleRunner $automatedRules,
    ) {
        $states = fn (): array => $this->savings->deviceStates();
        $this->baselineRunner = new StateTrackingRunner(new NoRules(), $states);
        $this->automatedRunner = new StateTrackingRunner($automatedRules, $states);
        $this->baselineEngine = new SimulationEngine($simulation, $loader, $this->baselineRunner, null, false);
        $this->automatedEngine = new SimulationEngine($simulation, $loader, $this->automatedRunner, null, false);
    }

    /** False while the RuleEngine (SCRUM-26) is not plugged in: savings are then 0. */
    public function automationAvailable(): bool
    {
        return !$this->automatedRunner->isNoRules();
    }

    /**
     * Runs both replays and stores the result.
     *
     * @return array<string, mixed> the stored run, plus the factors used
     * @throws ConflictException 409 while the simulation plays, without a scenario, or while another run is going
     */
    public function run(): array
    {
        if (!$this->savings->acquireLock()) {
            throw new ConflictException('A savings run is already going. Try again in a moment.');
        }
        try {
            $state = $this->baselineEngine->state();
            if ($state['running']) {
                throw new ConflictException('Pause the simulation before running the savings report.');
            }
            if ($state['scenario'] === null) {
                throw new ConflictException('Pick a scenario for the simulation first.');
            }
            $day = substr($state['sim_time'], 0, 10);
            [$dayStart, $dayEnd] = ["$day 00:00:00", "$day 23:59:59"];
            $snapshot = $this->savings->snapshot($dayStart, $dayEnd);

            try {
                $baselineKwh = $this->replay($this->baselineEngine, $this->baselineRunner, $dayStart, $dayEnd);
                $automatedKwh = $this->replay($this->automatedEngine, $this->automatedRunner, $dayStart, $dayEnd);
            } finally {
                $this->putBack($snapshot, $state, $dayStart, $dayEnd);
            }

            [$factor, $tariff] = $this->factors();
            $result = self::compare($baselineKwh, $automatedKwh, $factor, $tariff);
            $id = $this->savings->insertRun(
                (int) $state['scenario']['id'],
                $result['baseline_kwh'],
                $result['automated_kwh'],
                $result['co2_saved_kg'],
                $result['bdt_saved'],
            );
            $stored = $this->savings->findRun($id);

            return [
                'id' => $id,
                'scenario' => $state['scenario'],
                'day' => $day,
                ...$result,
                'carbon_factor_kg_per_kwh' => $factor,
                'tariff_bdt_per_kwh' => $tariff,
                'step_minutes' => self::STEP_MINUTES,
                'automation_available' => $this->automationAvailable(),
                'rule_decisions' => $this->automatedRunner->decisions(),
                'created_at' => $stored === null ? null : $stored['created_at'],
            ];
        } finally {
            $this->savings->releaseLock();
        }
    }

    /** @return array{automation_available: bool, latest: array<string, mixed>|null, runs: list<array<string, mixed>>} */
    public function history(int $limit = 10): array
    {
        $runs = array_map(self::runRow(...), $this->savings->recentRuns($limit));
        return [
            'automation_available' => $this->automationAvailable(),
            'latest' => $runs[0] ?? null,
            'runs' => $runs,
        ];
    }

    /**
     * The savings maths (FR-16): kWh saved, then kg CO2 and BDT from the settings.
     * Negative when automation used more, for example a rule that starts delayed loads.
     *
     * @return array{baseline_kwh: float, automated_kwh: float, saved_kwh: float, co2_saved_kg: float, bdt_saved: float}
     */
    public static function compare(float $baselineKwh, float $automatedKwh, float $carbonFactor, float $tariff): array
    {
        $saved = $baselineKwh - $automatedKwh;
        return [
            'baseline_kwh' => round($baselineKwh, 3),
            'automated_kwh' => round($automatedKwh, 3),
            'saved_kwh' => round($saved, 3),
            'co2_saved_kg' => round($saved * $carbonFactor, 3),
            'bdt_saved' => round($saved * $tariff, 2),
        ];
    }

    /**
     * @param array<string, mixed> $row a savings_runs row with scenario_name
     * @return array<string, mixed>
     */
    public static function runRow(array $row): array
    {
        $baseline = (float) $row['baseline_kwh'];
        $automated = (float) $row['automated_kwh'];
        return [
            'id' => (int) $row['id'],
            'scenario' => ['id' => (int) $row['scenario_id'], 'name' => $row['scenario_name']],
            'baseline_kwh' => $baseline,
            'automated_kwh' => $automated,
            'saved_kwh' => round($baseline - $automated, 3),
            'co2_saved_kg' => (float) $row['co2_saved_kg'],
            'bdt_saved' => (float) $row['bdt_saved'],
            'created_at' => $row['created_at'],
        ];
    }

    /** One replay of the day; returns its kWh. */
    private function replay(SimulationEngine $engine, StateTrackingRunner $runner, string $dayStart, string $dayEnd): float
    {
        $this->savings->switchAllOn();
        $initial = $this->savings->deviceStates();
        $runner->begin($initial);
        $engine->reset(); // clears the day's readings and scenario occupancy, back to 00:00
        do {
            $step = $engine->step(self::STEP_MINUTES);
            if ($step['running']) {
                throw new ConflictException('The simulation was started during the savings run. Pause it and run the report again.');
            }
        } while (!$step['day_over']);

        return EnergyIntegrator::kwh($this->savings->readingsOfDay($dayStart, $dayEnd), $runner->changes(), $initial);
    }

    /**
     * @param array<string, mixed> $snapshot from SavingsRepository::snapshot()
     * @param array<string, mixed> $state the engine state before the run
     */
    private function putBack(array $snapshot, array $state, string $dayStart, string $dayEnd): void
    {
        $this->simulation->begin();
        try {
            $this->savings->restore($snapshot, $dayStart, $dayEnd);
            $this->simulation->saveState($state['scenario']['id'] ?? null, $state['sim_time'], $state['speed'], false, null);
            $this->simulation->commit();
        } catch (Throwable $e) {
            $this->simulation->rollBack();
            throw $e;
        }
    }

    /** @return array{0: float, 1: float} carbon factor (kg/kWh) and tariff (BDT/kWh) */
    private function factors(): array
    {
        $all = $this->settings->all();
        $number = static fn (string $key, float $default): float =>
            isset($all[$key]) && is_numeric($all[$key]) && (float) $all[$key] >= 0 ? (float) $all[$key] : $default;
        return [
            $number('carbon_factor_kg_per_kwh', self::DEFAULT_CARBON_FACTOR),
            $number('tariff_bdt_per_kwh', self::DEFAULT_TARIFF),
        ];
    }
}
