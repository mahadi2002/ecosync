<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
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

    /** False when the automated replay has no rules (NoRules): savings are then 0. */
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
            [$baselineByDevice, $automatedByDevice] = $this->replayBoth($state, null);

            [$factor, $tariff] = $this->factors();
            $result = self::compare(array_sum($baselineByDevice), array_sum($automatedByDevice), $factor, $tariff);
            $byRule = self::splitByRule(
                $baselineByDevice,
                $automatedByDevice,
                $this->automatedRunner->touchedBy(),
                $this->automatedRunner->rules(),
                $factor,
                $tariff,
            );
            $id = $this->savings->insertRun(
                (int) $state['scenario']['id'],
                $result['baseline_kwh'],
                $result['automated_kwh'],
                $result['co2_saved_kg'],
                $result['bdt_saved'],
                $byRule,
            );
            $stored = $this->savings->findRun($id);

            return [
                'id' => $id,
                'scenario' => $state['scenario'],
                'day' => $day,
                ...$result,
                'by_rule' => $byRule,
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
     * Which rule saved how much (SCRUM-78). A device's saving is its baseline kWh minus its
     * automated kWh. When exactly one rule changed that device in the automated replay, the
     * whole saving is that rule's. Otherwise (two rules touched it, or it changed with no rule)
     * the saving goes to "combined", shown as its own row rather than guessed, so the rules
     * plus combined always add up to the total saving.
     *
     * @param array<int, float> $baselineByDevice device id => kWh with automation off
     * @param array<int, float> $automatedByDevice device id => kWh with the rules on
     * @param array<int, list<int>> $touchedBy device id => rules that changed it
     * @param array<int, array{name: string, decisions: int}> $rules rule id => name and applied decisions
     * @return array{rules: list<array{rule_id: int, name: string, decisions: int, kwh: float, kg: float, bdt: float}>,
     *               combined: array{kwh: float, kg: float, bdt: float}|null}
     */
    public static function splitByRule(
        array $baselineByDevice,
        array $automatedByDevice,
        array $touchedBy,
        array $rules,
        float $carbonFactor,
        float $tariff,
    ): array {
        $kwh = array_fill_keys(array_keys($rules), 0.0);
        $combined = 0.0;
        foreach ($baselineByDevice + $automatedByDevice as $deviceId => $_) {
            $saved = ($baselineByDevice[$deviceId] ?? 0.0) - ($automatedByDevice[$deviceId] ?? 0.0);
            $by = $touchedBy[$deviceId] ?? [];
            if (count($by) === 1 && isset($kwh[$by[0]])) {
                $kwh[$by[0]] += $saved;
            } else {
                $combined += $saved;
            }
        }
        $money = static fn (float $k): array => [
            'kwh' => round($k, 3),
            'kg' => round($k * $carbonFactor, 3),
            'bdt' => round($k * $tariff, 2),
        ];
        $rows = [];
        foreach ($rules as $ruleId => $rule) {
            $rows[] = ['rule_id' => $ruleId, 'name' => $rule['name'], 'decisions' => $rule['decisions'], ...$money($kwh[$ruleId])];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['kwh'], $a['rule_id']] <=> [$a['kwh'], $b['rule_id']]);
        return ['rules' => $rows, 'combined' => abs($combined) < 0.0005 ? null : $money($combined)];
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
            // null for runs stored before SCRUM-78: the page says the split is not available
            'by_rule' => isset($row['by_rule']) ? json_decode((string) $row['by_rule'], true) : null,
            'created_at' => $row['created_at'],
        ];
    }

    /**
     * One replay of the day, integrated over $readings (by default the readings this replay stored).
     *
     * @param list<array{device_id: int, second: int, watts: float}>|null $readings
     * @return array{0: array<int, float>, 1: list<array{device_id: int, second: int, watts: float}>} device id => kWh, and the readings used
     */
    private function replay(SimulationEngine $engine, StateTrackingRunner $runner, string $dayStart, string $dayEnd, ?array $readings = null): array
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

        $readings ??= $this->savings->readingsOfDay($dayStart, $dayEnd);
        return [EnergyIntegrator::kwhByDevice($readings, $runner->changes(), $initial), $readings];
    }

    /**
     * What-if (SCRUM-83): the same two replays on the scenario in $scenarioFile, with this calculator's
     * rules (SavingsCalculatorFactory::whatIf gives it only the chosen ones). Nothing is stored, and
     * everything the replays touched is put back as in run().
     *
     * @return array{baseline_kwh: float, automated_kwh: float, saved_kwh: float, kg: float, bdt: float,
     *               by_rule: array<string, mixed>, scenario: array{id: int, name: string, file: string}}
     * @throws ValidationException 400 for a file that is not a registered scenario
     * @throws ConflictException 409 while the simulation plays or another run is going
     */
    public function whatIf(string $scenarioFile): array
    {
        $scenario = $this->simulation->scenarioByFile($scenarioFile)
            ?? throw new ValidationException('scenario must be one of the scenario files in the scenarios table');
        if (!$this->savings->acquireLock()) {
            throw new ConflictException('A savings run or what-if is already going. Try again in a moment.');
        }
        try {
            $state = $this->baselineEngine->state();
            if ($state['running']) {
                throw new ConflictException('Pause the simulation before a what-if.');
            }
            [$baselineByDevice, $automatedByDevice] = $this->replayBoth($state, $scenario['id']);
        } finally {
            $this->savings->releaseLock();
        }
        [$factor, $tariff] = $this->factors();
        $result = self::compare(array_sum($baselineByDevice), array_sum($automatedByDevice), $factor, $tariff);
        return [
            'baseline_kwh' => $result['baseline_kwh'],
            'automated_kwh' => $result['automated_kwh'],
            'saved_kwh' => $result['saved_kwh'],
            'kg' => $result['co2_saved_kg'],
            'bdt' => $result['bdt_saved'],
            'by_rule' => self::splitByRule(
                $baselineByDevice,
                $automatedByDevice,
                $this->automatedRunner->touchedBy(),
                $this->automatedRunner->rules(),
                $factor,
                $tariff,
            ),
            'scenario' => $scenario,
        ];
    }

    /**
     * Snapshot, both replays (on $scenarioId if given, else the clock's scenario), then put everything
     * back, even if a replay failed.
     *
     * @param array<string, mixed> $state the engine state before the run
     * @return array{0: array<int, float>, 1: array<int, float>} device id => kWh, automation off and on
     */
    private function replayBoth(array $state, ?int $scenarioId): array
    {
        $day = substr($state['sim_time'], 0, 10);
        [$dayStart, $dayEnd] = ["$day 00:00:00", "$day 23:59:59"];
        $snapshot = $this->savings->snapshot($dayStart, $dayEnd);
        try {
            if ($scenarioId !== null) {
                $this->simulation->saveState($scenarioId, $state['sim_time'], $state['speed'], false, null);
            }
            // Both replays use the scenario's readings from the all-on baseline. The engine stores a reading
            // only for a device that is ON, so in the automated replay a light a rule switched off would
            // lose its readings and draw nothing after a rule switches it back on (SCRUM-77).
            [$baselineByDevice, $readings] = $this->replay($this->baselineEngine, $this->baselineRunner, $dayStart, $dayEnd);
            [$automatedByDevice] = $this->replay($this->automatedEngine, $this->automatedRunner, $dayStart, $dayEnd, $readings);
        } finally {
            $this->putBack($snapshot, $state, $dayStart, $dayEnd);
        }
        return [$baselineByDevice, $automatedByDevice];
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
