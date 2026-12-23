<?php
declare(strict_types=1);

namespace App\Simulation;

use Closure;
use DateTimeImmutable;

/**
 * Wraps the rules for a savings replay (FR-16) and notes, after every rule run, which
 * devices changed state and at what simulated time.
 *
 * DeviceStateRepository::changeState() writes device_state_log rows without sim_time,
 * so the log cannot say when in the simulated day a rule acted. Reading the device
 * states right after each run gives that time, whatever the rules write to the log.
 * The time is the second the rules ran at, which is the end of each engine step.
 */
final class StateTrackingRunner implements RuleRunner
{
    /** @var array<int, string> */
    private array $last = [];
    /** @var list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: float, rule_id?: int}> */
    private array $changes = [];
    private int $decisions = 0;
    /** @var array<int, array<int, true>> device id => ids of the rules that changed it (SCRUM-78) */
    private array $touchedBy = [];
    /** @var array<int, array{name: string, decisions: int}> rule id => name and applied decisions (SCRUM-78) */
    private array $rules = [];
    /** @var array<int, true> devices a comfort rule changed (SCRUM-90) */
    private array $comfortTouched = [];

    /** @param Closure(): array<int, string> $deviceStates device id => state, read now */
    public function __construct(
        private readonly RuleRunner $inner,
        private readonly Closure $deviceStates,
    ) {
    }

    /**
     * Starts a new replay from these states.
     *
     * @param array<int, string> $initialStates device id => state
     */
    public function begin(array $initialStates): void
    {
        $this->last = $initialStates;
        $this->changes = [];
        $this->decisions = 0;
        $this->touchedBy = [];
        $this->rules = [];
        $this->comfortTouched = [];
    }

    public function run(DateTimeImmutable $simTime): array
    {
        $decisions = $this->inner->run($simTime);
        $this->decisions += count($decisions);
        foreach ($decisions as $d) {
            if (($d['outcome'] ?? null) !== 'APPLIED' || !isset($d['rule_id'], $d['device_id'])) {
                continue; // a refused or unsupported decision changed nothing
            }
            $ruleId = (int) $d['rule_id'];
            if (($d['comfort'] ?? false) === true) {
                // a comfort rule gives back part of a saving rule's saving: it is netted into that rule (SCRUM-90)
                $this->comfortTouched[(int) $d['device_id']] = true;
            } else {
                $this->touchedBy[(int) $d['device_id']][$ruleId] = true;
            }
            $this->rules[$ruleId] ??= ['name' => (string) ($d['rule'] ?? "Rule $ruleId"), 'decisions' => 0];
            $this->rules[$ruleId]['decisions']++;
        }
        $second = SimulationEngine::secondOfDay($simTime->format('Y-m-d H:i:s'));
        if ($decisions === []) {
            return []; // no rule acted, and in a replay nothing else changes a device
        }
        $switchedBy = []; // device id => the rule that changed its state in this run
        foreach ($decisions as $d) {
            if (($d['outcome'] ?? null) === 'APPLIED' && isset($d['rule_id'], $d['device_id']) && !isset($d['setpoint_to'])) {
                $switchedBy[(int) $d['device_id']] = (int) $d['rule_id'];
            }
        }
        $now = ($this->deviceStates)();
        foreach ($now as $deviceId => $state) {
            if (($this->last[$deviceId] ?? null) !== $state) {
                $this->changes[] = ['device_id' => $deviceId, 'second' => $second, 'state' => $state]
                    + (isset($switchedBy[$deviceId]) ? ['rule_id' => $switchedBy[$deviceId]] : []);
            }
        }
        foreach ($decisions as $d) {
            // rule 2 keeps the AC ON and lowers its draw through the setpoint (SCRUM-76)
            if (($d['outcome'] ?? null) === 'APPLIED' && isset($d['setpoint_to'], $d['device_id'])) {
                $deviceId = (int) $d['device_id'];
                $this->changes[] = [
                    'device_id' => $deviceId,
                    'second' => $second,
                    'state' => $now[$deviceId] ?? 'ON',
                    'category' => 'HVAC',
                    'setpoint_c' => (float) $d['setpoint_to'],
                ] + (isset($d['rule_id']) ? ['rule_id' => (int) $d['rule_id']] : []);
            }
        }
        $this->last = $now;
        return $decisions;
    }

    /** @return list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: float, rule_id?: int}> */
    public function changes(): array
    {
        return $this->changes;
    }

    /** How many decisions the rules reported during this replay. */
    public function decisions(): int
    {
        return $this->decisions;
    }

    /**
     * Which saving rules changed each device in this replay (only APPLIED decisions). Comfort rules
     * (SCRUM-90) are left out, so their effect is netted into the saving rule; a device only a
     * comfort rule changed is listed with no rule.
     *
     * @return array<int, list<int>> device id => rule ids
     */
    public function touchedBy(): array
    {
        $touched = array_map(static fn (array $ids): array => array_keys($ids), $this->touchedBy);
        // a device only a comfort rule changed (an AC switched on in a hot room) has no saving rule:
        // it is listed with no rule, so its extra use shows under "combined"
        foreach ($this->comfortTouched as $deviceId => $_) {
            $touched[$deviceId] ??= [];
        }
        return $touched;
    }

    /** @return array<int, array{name: string, decisions: int}> rule id => name and applied decisions */
    public function rules(): array
    {
        return $this->rules;
    }

    public function isNoRules(): bool
    {
        return $this->inner instanceof NoRules;
    }
}
