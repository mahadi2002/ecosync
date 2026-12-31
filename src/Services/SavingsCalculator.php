<?php
declare(strict_types=1);

namespace App\Services;

use App\Energy\Prices;
use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;
use App\Repositories\SavingsRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Simulation\CarefulPeople;
use App\Simulation\EnergyIntegrator;
use App\Simulation\NoRules;
use App\Simulation\RuleRunner;
use App\Simulation\ScenarioException;
use App\Simulation\ScenarioLoader;
use App\Simulation\ScenarioRow;
use App\Simulation\SimulationEngine;
use App\Simulation\StateTrackingRunner;

/**
 * Savings report (FR-16, SCRUM-36): replays the scenario day twice, once with
 * automation off (baseline, NoRules) and once with the rules on, and compares
 * kWh, kg CO2 and BDT. Each run is stored in savings_runs.
 *
 * A run, while the simulation is paused:
 * 1. gives its own connection a private copy of the devices, the clock and the logs
 *    (SavingsRepository::beginPrivateCopy), so nobody else sees the replays;
 * 2. for each replay: every device ON with no override, reset to 00:00, step through the
 *    day in 15-minute steps (the rules run after each step), then integrate the readings;
 * 3. drops the copy, also when a replay failed. The real tables were never touched, so there
 *    is nothing to put back, even after a crash.
 *
 * Both replays start with every device ON so that they start the same, whatever the last
 * demo or manual switch left behind. That is "nobody switches anything off", which is
 * what automation off means; the scenario's readings decide how much each device draws.
 *
 * CO2 is counted by time of day: each kWh, in both replays, at the grid carbon the scenario
 * sets at that time ("17:00,carbon,grid,680"), the same values the rules decide on. Before the
 * scenario's first carbon row, or in a scenario with none, the carbon_factor_kg_per_kwh setting
 * is used. So a kWh a rule saves in the high-carbon evening counts for more CO2 than one saved
 * at noon. Money works the same way: each kWh, in both replays, at the price of its place at that hour
 * (App\Energy\Prices), so a kWh saved in the peak hours is worth more. A stored run keeps the money and the
 * price it was counted at (price_note); a run from before that has none and was counted at BDT 8 all day.
 *
 * A paused EV charger is not a saving: savedAndHeldBack() reports that charge on its own.
 */
final class SavingsCalculator
{
    public const STEP_MINUTES = 15;
    public const DEFAULT_CARBON_FACTOR = 0.55;
    /** The price of a run stored before price_note (migration 038). Its hours are not stored, so it is not counted again. */
    public const OLD_PRICE = 'BDT 8.00 per kWh all day, the price used until December 2026';

    private readonly SimulationEngine $baselineEngine;
    private readonly SimulationEngine $automatedEngine;
    private readonly StateTrackingRunner $baselineRunner;
    private readonly StateTrackingRunner $automatedRunner;
    /** @var array<int, array<int, array{kwh: float, kg: float, bdt: float}>> device id => rule id => saving in the automated replay */
    private array $savedByRule = [];

    public function __construct(
        private readonly SimulationRepository $simulation,
        private readonly ScenarioLoader $loader,
        private readonly SavingsRepository $savings,
        private readonly SettingsRepository $settings,
        private readonly Prices $prices,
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
            $factor = $this->carbonFactor();
            $replays = $this->replayBoth($state, null, $factor);

            $result = self::compare(
                array_sum($replays['baseline_kwh']),
                array_sum($replays['automated_kwh']),
                $factor,
                array_sum($replays['baseline_bdt']) - array_sum($replays['automated_bdt']),
                array_sum($replays['baseline_kg']) - array_sum($replays['automated_kg']),
            );
            $byRule = self::splitByRule(
                $replays['baseline_kwh'],
                $replays['automated_kwh'],
                $this->automatedRunner->touchedBy(),
                $this->automatedRunner->rules(),
                $factor,
                self::savedBdt($replays),
                $replays['baseline_kg'],
                $replays['automated_kg'],
                $this->savedByRule,
            );
            $id = $this->savings->insertRun(
                (int) $state['scenario']['id'],
                $result['baseline_kwh'],
                $result['automated_kwh'],
                $result['co2_saved_kg'],
                $result['bdt_saved'],
                $byRule,
                $replays['price_note'],
                $replays['careful'],
            );
            $stored = $this->savings->findRun($id);
            $pauses = $this->savings->chargingPauseRuleIds();
            $parts = self::savedAndHeldBack($result, $byRule, $pauses);

            return [
                'id' => $id,
                'scenario' => $state['scenario'],
                'day' => $day,
                ...$result,
                ...$parts,
                'by_rule' => self::markHeldBack($byRule, $pauses),
                'careful' => $replays['careful'],
                'carbon_factor_kg_per_kwh' => $factor,
                'carbon_by_time' => $replays['carbon_by_time'],
                'price_note' => $replays['price_note'],
                'step_minutes' => self::STEP_MINUTES,
                'automation_available' => $this->automationAvailable(),
                'rule_decisions' => $this->automatedRunner->decisions(),
                'coverage' => $this->coverage($this->simulation->scenarioAndTime()['csv_path'] ?? null),
                'created_at' => $stored === null ? null : $stored['created_at'],
            ];
        } finally {
            $this->savings->releaseLock();
        }
    }

    /**
     * How many of the building's devices a scenario day has readings for (CALC-13): only those are counted in a
     * comparison, the others draw nothing in it.
     *
     * @return array{devices: int, total: int}|null null without a scenario or when its file cannot be read
     */
    public function coverage(?string $file): ?array
    {
        if ($file === null) {
            return null;
        }
        try {
            $rows = $this->loader->load($file);
        } catch (ScenarioException) {
            return null;
        }
        $names = [];
        foreach ($rows as $row) {
            if ($row->type === ScenarioRow::READING) {
                $names[$row->target] = $row->target;
            }
        }
        return $this->simulation->devicesNamed(array_values($names));
    }

    /**
     * The registered scenario days with their coverage, for the Planner.
     *
     * @return list<array{id: int, name: string, file: string, coverage: array{devices: int, total: int}|null}>
     */
    public function scenarioDays(): array
    {
        return array_map(fn (array $s): array => $s + ['coverage' => $this->coverage($s['file'])], $this->simulation->scenarios());
    }

    /**
     * 'day' is the scenario the next run would replay.
     *
     * @return array{automation_available: bool, latest: array<string, mixed>|null, runs: list<array<string, mixed>>,
     *               day: array{name: string, coverage: array{devices: int, total: int}|null}|null}
     */
    public function history(int $limit = 10): array
    {
        $runs = array_map(self::runRow(...), $this->savings->recentRuns($limit));
        $files = array_column($this->simulation->scenarios(), null, 'id');
        if ($runs !== []) {
            $runs[0]['coverage'] = $this->coverage($files[$runs[0]['scenario']['id']]['file'] ?? null);
        }
        $file = $this->simulation->scenarioAndTime()['csv_path'] ?? null;
        $day = $file === null ? null : $this->simulation->scenarioByFile($file);
        return [
            'automation_available' => $this->automationAvailable(),
            'latest' => $runs[0] ?? null,
            'runs' => $runs,
            'day' => $day === null ? null : ['name' => $day['name'], 'coverage' => $this->coverage($file)],
        ];
    }

    /**
     * The savings maths (FR-16): kWh saved, then kg CO2 and the BDT the replays differ by.
     * Negative when automation used more, for example a rule that starts delayed loads.
     * $co2SavedKg, when given, is the CO2 already counted by time of day; otherwise the kWh
     * saved times the flat carbon factor.
     *
     * @return array{baseline_kwh: float, automated_kwh: float, saved_kwh: float, co2_saved_kg: float, bdt_saved: float}
     */
    public static function compare(float $baselineKwh, float $automatedKwh, float $carbonFactor, float $bdtSaved, ?float $co2SavedKg = null): array
    {
        $saved = $baselineKwh - $automatedKwh;
        return [
            'baseline_kwh' => round($baselineKwh, 3),
            'automated_kwh' => round($automatedKwh, 3),
            'saved_kwh' => round($saved, 3),
            'co2_saved_kg' => round($co2SavedKg ?? $saved * $carbonFactor, 3),
            'bdt_saved' => round($bdtSaved, 2),
        ];
    }

    /**
     * Which rule saved how much (SCRUM-78). A device's saving is its baseline kWh minus its
     * automated kWh. When exactly one rule changed that device in the automated replay, the
     * whole saving is that rule's. Otherwise (two rules touched it, or it changed with no rule)
     * the saving goes to "combined", shown as its own row rather than guessed, so the rules
     * plus combined always add up to the total saving.
     * With $savedByRule (EnergyIntegrator::savedByRule) a device two rules touched is split exactly: each rule gets what
     * was saved while its own change held. An AC can be off in an empty room and run at 26 C later the same day.
     * With $baselineKgByDevice and $automatedKgByDevice (CO2 counted by time of day), a rule's kg
     * is its devices' kg saved the same way; without them, its kWh times the flat factor. Its money is its devices'
     * BDT saved ($bdtSavedByDevice), each kWh at the price of its hour.
     *
     * @param array<int, float> $baselineByDevice device id => kWh with automation off
     * @param array<int, float> $automatedByDevice device id => kWh with the rules on
     * @param array<int, list<int>> $touchedBy device id => rules that changed it
     * @param array<int, array{name: string, decisions: int}> $rules rule id => name and applied decisions
     * @param array<int, float> $bdtSavedByDevice device id => BDT saved
     * @param array<int, float>|null $baselineKgByDevice device id => kg CO2 with automation off
     * @param array<int, float>|null $automatedKgByDevice device id => kg CO2 with the rules on
     * @param array<int, array<int, array{kwh: float, kg: float, bdt: float}>> $savedByRule device id => rule id => saving
     * @return array{rules: list<array{rule_id: int, name: string, decisions: int, kwh: float, kg: float, bdt: float}>,
     *               combined: array{kwh: float, kg: float, bdt: float}|null}
     */
    public static function splitByRule(
        array $baselineByDevice,
        array $automatedByDevice,
        array $touchedBy,
        array $rules,
        float $carbonFactor,
        array $bdtSavedByDevice,
        ?array $baselineKgByDevice = null,
        ?array $automatedKgByDevice = null,
        array $savedByRule = [],
    ): array {
        $byTime = $baselineKgByDevice !== null && $automatedKgByDevice !== null;
        $kwh = array_fill_keys(array_keys($rules), 0.0);
        $kg = $kwh;
        $bdt = $kwh;
        $combined = 0.0;
        $combinedKg = 0.0;
        $combinedBdt = 0.0;
        foreach ($baselineByDevice + $automatedByDevice as $deviceId => $_) {
            $saved = ($baselineByDevice[$deviceId] ?? 0.0) - ($automatedByDevice[$deviceId] ?? 0.0);
            $savedKg = $byTime
                ? ($baselineKgByDevice[$deviceId] ?? 0.0) - ($automatedKgByDevice[$deviceId] ?? 0.0)
                : $saved * $carbonFactor;
            $savedBdt = $bdtSavedByDevice[$deviceId] ?? 0.0;
            $by = $touchedBy[$deviceId] ?? [];
            if (count($by) === 1 && isset($kwh[$by[0]])) {
                $kwh[$by[0]] += $saved;
                $kg[$by[0]] += $savedKg;
                $bdt[$by[0]] += $savedBdt;
            } elseif (count($by) > 1 && isset($savedByRule[$deviceId]) && array_diff_key($savedByRule[$deviceId], $kwh) === []) {
                foreach ($savedByRule[$deviceId] as $ruleId => $part) {
                    $kwh[$ruleId] += $part['kwh'];
                    $kg[$ruleId] += $part['kg'];
                    $bdt[$ruleId] += $part['bdt'];
                }
            } else {
                $combined += $saved;
                $combinedKg += $savedKg;
                $combinedBdt += $savedBdt;
            }
        }
        $row = static fn (float $k, float $c, float $b): array => [
            'kwh' => round($k, 3),
            'kg' => round($c, 3),
            'bdt' => round($b, 2),
        ];
        $rows = [];
        foreach ($rules as $ruleId => $rule) {
            $rows[] = ['rule_id' => $ruleId, 'name' => $rule['name'], 'decisions' => $rule['decisions'], ...$row($kwh[$ruleId], $kg[$ruleId], $bdt[$ruleId])];
        }
        usort($rows, static fn (array $a, array $b): int => [$b['kwh'], $a['rule_id']] <=> [$a['kwh'], $b['rule_id']]);
        return ['rules' => $rows, 'combined' => abs($combined) < 0.0005 ? null : $row($combined, $combinedKg, $combinedBdt)];
    }

    /**
     * Energy saved, apart from charging held back. A rule that pauses an EV charger saves no energy: the car leaves with
     * less charge, or takes it later. So its kWh, CO2 and money are reported on their own, never as a saving.
     *
     * @param array{baseline_kwh: float|string, automated_kwh: float|string, co2_saved_kg: float|string, bdt_saved: float|string} $totals
     * @param array{rules: list<array{rule_id: int, kwh: float, kg: float, bdt: float}>}|null $byRule
     * @param list<int> $pauseRuleIds the rules that pause charging
     * @return array{saved_kwh: float, co2_saved_kg: float, bdt_saved: float, held_back: array{kwh: float, kg: float, bdt: float}}
     */
    public static function savedAndHeldBack(array $totals, ?array $byRule, array $pauseRuleIds): array
    {
        $held = ['kwh' => 0.0, 'kg' => 0.0, 'bdt' => 0.0];
        foreach ($byRule['rules'] ?? [] as $rule) {
            if (in_array($rule['rule_id'], $pauseRuleIds, true)) {
                foreach ($held as $key => $sum) {
                    $held[$key] = round($sum + $rule[$key], 3);
                }
            }
        }
        return [
            'saved_kwh' => round((float) $totals['baseline_kwh'] - (float) $totals['automated_kwh'] - $held['kwh'], 3) + 0.0, // + 0.0: a rounded -0.0 becomes 0.0
            'co2_saved_kg' => round((float) $totals['co2_saved_kg'] - $held['kg'], 3) + 0.0,
            'bdt_saved' => round((float) $totals['bdt_saved'] - $held['bdt'], 2) + 0.0,
            'held_back' => $held,
        ];
    }

    /**
     * The same for a stored run; pause_rules is SavingsRepository::PAUSE_RULES_SQL.
     *
     * @param array<string, mixed> $row
     * @return array{saved_kwh: float, co2_saved_kg: float, bdt_saved: float, held_back: array{kwh: float, kg: float, bdt: float}}
     */
    public static function savedInRow(array $row): array
    {
        return self::savedAndHeldBack(
            $row,
            isset($row['by_rule']) ? json_decode((string) $row['by_rule'], true) : null,
            self::pauseRules($row),
        );
    }

    /**
     * @param array<string, mixed> $row
     * @return list<int>
     */
    private static function pauseRules(array $row): array
    {
        return array_map(intval(...), array_values(array_filter(explode(',', (string) ($row['pause_rules'] ?? '')))));
    }

    /**
     * Each rule of the split says whether its kWh are charge held back rather than a saving.
     *
     * @param array<string, mixed>|null $byRule
     * @param list<int> $pauseRuleIds
     * @return array<string, mixed>|null
     */
    private static function markHeldBack(?array $byRule, array $pauseRuleIds): ?array
    {
        foreach ($byRule['rules'] ?? [] as $i => $rule) {
            $byRule['rules'][$i]['held_back'] = in_array($rule['rule_id'], $pauseRuleIds, true);
        }
        return $byRule;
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
            ...self::savedInRow($row),
            // null for runs stored before SCRUM-78: the page says the split is not available
            'by_rule' => self::markHeldBack(isset($row['by_rule']) ? json_decode((string) $row['by_rule'], true) : null, self::pauseRules($row)),
            'careful' => isset($row['careful']) ? json_decode((string) $row['careful'], true) : null, // null: a run from before migration 047
            'price_note' => $row['price_note'] ?? self::OLD_PRICE,
            'created_at' => $row['created_at'],
        ];
    }

    /**
     * @param array{baseline_bdt: array<int, float>, automated_bdt: array<int, float>} $replays
     * @return array<int, float> device id => BDT
     */
    private static function savedBdt(array $replays): array
    {
        $saved = $replays['baseline_bdt'];
        foreach ($replays['automated_bdt'] as $deviceId => $bdt) {
            $saved[$deviceId] = ($saved[$deviceId] ?? 0.0) - $bdt;
        }
        return $saved;
    }

    /**
     * One replay of the day, integrated over $readings (by default the readings this replay stored).
     *
     * @param array<int, float> $carbonFrom second of the day => kg CO2 per kWh from then on
     * @param array<int, array<int, float>> $priceFrom device id => second of the day => BDT per kWh from then on
     * @param list<array{device_id: int, second: int, watts: float}>|null $readings
     * @return array{0: array<int, float>, 1: list<array{device_id: int, second: int, watts: float}>, 2: array<int, float>, 3: array<int, float>}
     *         device id => kWh, the readings used, device id => kg CO2 and device id => BDT
     */
    private function replay(
        SimulationEngine $engine,
        StateTrackingRunner $runner,
        string $dayStart,
        string $dayEnd,
        array $carbonFrom,
        float $factor,
        array $priceFrom,
        ?array $readings = null,
    ): array {
        $this->savings->switchAllOn();
        $initial = $this->savings->deviceStates();
        $runner->begin($initial);
        $engine->reset(); // clears the day's readings and scenario occupancy, back to 00:00
        do {
            $step = $engine->step(self::STEP_MINUTES);
        } while (!$step['day_over']);

        $readings ??= $this->savings->readingsOfDay($dayStart, $dayEnd);
        $changes = $runner->changes();
        $this->savedByRule = EnergyIntegrator::savedByRule($readings, $changes, $carbonFrom, $factor, $priceFrom); // the last replay is the automated one
        return [
            EnergyIntegrator::kwhByDevice($readings, $changes, $initial),
            $readings,
            EnergyIntegrator::kgCo2ByDevice($readings, $changes, $initial, $carbonFrom, $factor),
            EnergyIntegrator::bdtByDevice($readings, $changes, $initial, $priceFrom),
        ];
    }

    /**
     * What-if (SCRUM-83): the same two replays on the scenario in $scenarioFile, with this calculator's
     * rules (SavingsCalculatorFactory::whatIf gives it only the chosen ones). Nothing is stored, and
     * the real tables are not touched, as in run().
     *
     * @return array{baseline_kwh: float, automated_kwh: float, saved_kwh: float, kg: float, bdt: float,
     *               held_back: array{kwh: float, kg: float, bdt: float}, by_rule: array<string, mixed>, price_note: string, scenario: array{id: int, name: string, file: string},
     *               coverage: array{devices: int, total: int}|null}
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
            $factor = $this->carbonFactor();
            $replays = $this->replayBoth($state, $scenario['id'], $factor);
        } finally {
            $this->savings->releaseLock();
        }
        $result = self::compare(
            array_sum($replays['baseline_kwh']),
            array_sum($replays['automated_kwh']),
            $factor,
            array_sum($replays['baseline_bdt']) - array_sum($replays['automated_bdt']),
            array_sum($replays['baseline_kg']) - array_sum($replays['automated_kg']),
        );
        $byRule = self::splitByRule(
            $replays['baseline_kwh'],
            $replays['automated_kwh'],
            $this->automatedRunner->touchedBy(),
            $this->automatedRunner->rules(),
            $factor,
            self::savedBdt($replays),
            $replays['baseline_kg'],
            $replays['automated_kg'],
            $this->savedByRule,
        );
        $pauses = $this->savings->chargingPauseRuleIds();
        $parts = self::savedAndHeldBack($result, $byRule, $pauses);
        return [
            'baseline_kwh' => $result['baseline_kwh'],
            'automated_kwh' => $result['automated_kwh'],
            'saved_kwh' => $parts['saved_kwh'],
            'kg' => $parts['co2_saved_kg'],
            'bdt' => $parts['bdt_saved'],
            'held_back' => $parts['held_back'],
            'by_rule' => self::markHeldBack($byRule, $pauses),
            'price_note' => $replays['price_note'],
            'scenario' => $scenario,
            'coverage' => $this->coverage($scenario['file']),
        ];
    }

    /**
     * Both replays (on $scenarioId if given, else the clock's scenario) on a private copy of the tables,
     * which is dropped afterwards, even if a replay failed.
     *
     * @param array<string, mixed> $state the engine state before the run
     * @param float $factor kg CO2 per kWh where the scenario sets no grid carbon
     * @return array{careful: array{without_rules_kwh: float, with_rules_kwh: float, saved_kwh: float, held_back_kwh: float}|null,
     *               baseline_kwh: array<int, float>, automated_kwh: array<int, float>,
     *               baseline_kg: array<int, float>, automated_kg: array<int, float>,
     *               baseline_bdt: array<int, float>, automated_bdt: array<int, float>, price_note: string, carbon_by_time: bool}
     *         per device id, automation off and on; carbon_by_time is false when the scenario sets no grid carbon
     */
    private function replayBoth(array $state, ?int $scenarioId, float $factor): array
    {
        $day = substr($state['sim_time'], 0, 10);
        [$dayStart, $dayEnd] = ["$day 00:00:00", "$day 23:59:59"];
        try {
            $this->savings->beginPrivateCopy($dayStart, $dayEnd);
            if ($scenarioId !== null) {
                $this->simulation->saveState($scenarioId, $state['sim_time'], $state['speed'], false, null);
            }
            $carbonFrom = $this->carbonFrom();
            $siteOf = $this->savings->deviceSites();
            $priceFrom = array_map($this->prices->through(...), $siteOf);
            // Both replays use the scenario's readings from the all-on baseline. The engine stores a reading
            // only for a device that is ON, so in the automated replay a light a rule switched off would
            // lose its readings and draw nothing after a rule switches it back on (SCRUM-77).
            [$baselineKwh, $readings, $baselineKg, $baselineBdt] = $this->replay(
                $this->baselineEngine, $this->baselineRunner, $dayStart, $dayEnd, $carbonFrom, $factor, $priceFrom
            );
            [$automatedKwh, , $automatedKg, $automatedBdt] = $this->replay(
                $this->automatedEngine, $this->automatedRunner, $dayStart, $dayEnd, $carbonFrom, $factor, $priceFrom, $readings
            );
            $careful = $this->careful($readings);
        } finally {
            $this->savings->endPrivateCopy();
        }
        return [
            'careful' => $careful,
            'baseline_kwh' => $baselineKwh,
            'automated_kwh' => $automatedKwh,
            'baseline_kg' => $baselineKg,
            'automated_kg' => $automatedKg,
            'baseline_bdt' => $baselineBdt,
            'automated_bdt' => $automatedBdt,
            'price_note' => $this->prices->note(array_values(array_unique(array_intersect_key($siteOf, $baselineKwh)))),
            'carbon_by_time' => $carbonFrom !== [],
        ];
    }

    /**
     * The same two days with people who switch the lights, ACs and projector of a room off after its last use
     * (CarefulPeople): what the rules still save then. The first comparison is the best case for the rules, this one a strict one.
     *
     * @param list<array{device_id: int, second: int, watts: float}> $readings
     * @return array{without_rules_kwh: float, with_rules_kwh: float, saved_kwh: float, held_back_kwh: float}|null null without a scenario file
     */
    private function careful(array $readings): ?array
    {
        $file = $this->simulation->scenarioAndTime()['csv_path'] ?? null;
        if ($file === null) {
            return null;
        }
        $devices = $this->savings->devicesWithRoom();
        $offAt = CarefulPeople::offAt($this->loader->load($file), $devices);
        $without = EnergyIntegrator::kwhByDevice($readings, CarefulPeople::apply([], $offAt));
        $with = EnergyIntegrator::kwhByDevice($readings, CarefulPeople::apply($this->automatedRunner->changes(), $offAt));
        $held = 0.0; // a paused charger saves nothing here either
        foreach ($devices as $d) {
            $held += $d['category'] === 'EV_CHARGER' ? ($without[$d['id']] ?? 0.0) - ($with[$d['id']] ?? 0.0) : 0.0;
        }
        return [
            'without_rules_kwh' => round(array_sum($without), 3),
            'with_rules_kwh' => round(array_sum($with), 3),
            'saved_kwh' => round(array_sum($without) - array_sum($with) - $held, 3) + 0.0,
            'held_back_kwh' => round($held, 3) + 0.0,
        ];
    }

    /**
     * The grid carbon the clock's scenario sets through the day, as kg CO2 per kWh.
     *
     * @return array<int, float> second of the day => kg CO2 per kWh from then on; empty when the scenario sets none
     */
    private function carbonFrom(): array
    {
        $file = $this->simulation->scenarioAndTime()['csv_path'] ?? null;
        return $file === null ? [] : self::carbonSteps($this->loader->load($file));
    }

    /**
     * @param list<ScenarioRow> $rows a scenario's rows, in time order
     * @return array<int, float> second of the day => kg CO2 per kWh from then on
     */
    public static function carbonSteps(array $rows): array
    {
        $steps = [];
        foreach ($rows as $row) {
            if ($row->type === ScenarioRow::CARBON) {
                $steps[$row->minute * 60] = $row->value / 1000;
            }
        }
        return $steps;
    }

    /** kg CO2 per kWh where the scenario sets no grid carbon. */
    private function carbonFactor(): float
    {
        $value = $this->settings->all()['carbon_factor_kg_per_kwh'] ?? null;
        return is_numeric($value) && (float) $value >= 0 ? (float) $value : self::DEFAULT_CARBON_FACTOR;
    }
}
