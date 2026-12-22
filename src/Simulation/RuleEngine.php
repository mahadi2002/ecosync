<?php
declare(strict_types=1);

namespace App\Simulation;

use App\Exceptions\ConflictException;
use App\Repositories\DashboardRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Services\DashboardService;
use App\Services\DeviceStateMachine;
use Closure;
use DateTimeImmutable;

/**
 * Applies the FR-10 rules once per simulation tick (SCRUM-26, NFR-03).
 *
 * Rules come from the rules table. condition_key and action_key pick code from the fixed
 * maps below; an unknown key is ignored. Conflict order, per run:
 *  1. Safety first: a rule never switches off or pauses a safety-critical device. The
 *     attempt is skipped and $onSafetyBlocked(deviceId, ruleName, simTime) is called.
 *  2. Priority: rules run in rules.priority order, LOWER NUMBER FIRST (1 beats 4). The
 *     first rule that wants a device owns it for this run, even if the device is already
 *     in the wanted state, so a lower-priority rule cannot undo it.
 *  3. A device with override_until later than the simulated time is left alone.
 *  4. A device a schedule keeps ON at this moment ($keptOn, SCRUM-121) is never switched OFF by a
 *     rule. Other actions still apply to it: an EV charger is still paused at high carbon.
 * Every change goes through DeviceStateMachine and is logged as source RULE with rule_id
 * and sim_time. A condition with grace_minutes must have held that long (the empty-zone
 * time comes from occupancy_log at the simulated time).
 *
 * Rule 2 raises an ON air conditioner's setpoint from the normal 24 C to 26 C (SCRUM-76).
 * The state stays ON; the raise is logged as an ON -> ON RULE row. While carbon stays high
 * it does nothing more, so the setpoint never climbs past 26 C.
 * "Delayed heavy loads" (rule 4) are devices a rule delayed: PAUSED or THROTTLED ones.
 *
 * Comfort rules (SCRUM-90) undo what a saving rule did once the reason is gone, and only that:
 * a change a person made is never undone. They have higher priority numbers than the saving
 * rules, so in a high-carbon hour the saving rules win. Rule 6 restarts EV chargers a rule
 * paused, rule 7 puts a setpoint a rule raised back to 24 C (both when carbon is not high), and
 * rule 8 switches on the ACs of an occupied room when it is 28 C or more outside (the outdoor
 * temperature stands in for a room sensor).
 *
 * Solar and grid (CR-003), per place, from the energy flow of the minute just recorded ($energy):
 *  - SOLAR_SURPLUS holds in the rooms of a place whose sun alone would run its EV chargers;
 *    RUN_ON_SURPLUS_SOLAR restarts the chargers a rule paused there, and the high-carbon pause leaves
 *    chargers there alone (they run on the place's own solar, not on the grid's carbon).
 *  - PEAK_OVER_LIMIT holds in the rooms of a place whose grid import in the peak hours, with its
 *    paused chargers counted back in, is above the place's limit; PAUSE_EV_AT_PEAK pauses its chargers.
 *    It has priority 2, so while it holds the carbon comfort rule cannot restart them.
 * Without $energy (the savings replays) neither condition ever holds.
 */
final class RuleEngine implements RuleRunner
{
    public const SETPOINT_NORMAL_C = 24.0;
    public const SETPOINT_RAISE_C = 2.0;
    /** Rule 8 (SCRUM-90): an occupied room's ACs come on from this outdoor temperature. */
    public const HOT_C = 28.0;
    /**
     * Actions that give back comfort rather than save (rules 5 to 8). In the savings split their
     * effect is netted into the saving rule that changed the same device (SCRUM-90).
     */
    public const COMFORT_ACTIONS = ['LIGHTS_ON_OCCUPIED', 'RESUME_EV_CHARGERS', 'RESTORE_AC_SETPOINT', 'AC_ON_OCCUPIED'];

    private readonly DeviceStateMachine $machine;

    /**
     * @param (Closure(int, string, DateTimeImmutable): void)|null $onSafetyBlocked deviceId, ruleName, simTime
     * @param (Closure(string): array{carbon: int|null, solar: float|null})|null $scenarioLevels
     *        carbon and solar the scenario sets at a simulated time (SCRUM-89); they win over the live cache
     * @param (Closure(string): list<int>)|null $keptOn device ids a schedule keeps ON at a simulated time
     *        (Y-m-d H:i:s): no rule switches them OFF then (SCRUM-121)
     * @param (Closure(string): array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>)|null $energy
     *        each place's solar surplus and peak state at a simulated time (CR-003)
     */
    public function __construct(
        private readonly RuleEngineRepository $rules,
        private readonly DeviceStateRepository $devices,
        private readonly DashboardRepository $dashboard,
        private readonly ?Closure $onSafetyBlocked = null,
        ?DeviceStateMachine $machine = null,
        private readonly ?Closure $scenarioLevels = null,
        private readonly ?Closure $keptOn = null,
        private readonly ?Closure $energy = null,
    ) {
        $this->machine = $machine ?? new DeviceStateMachine();
    }

    public function run(DateTimeImmutable $simTime): array
    {
        $rules = $this->rules->enabledRules();
        if ($rules === []) {
            return [];
        }
        $now = $simTime->format('Y-m-d H:i:s');
        $deviceRows = $this->rules->devices();
        $byId = [];
        foreach ($deviceRows as $d) {
            $byId[(int) $d['id']] = $d;
        }
        $context = ['now' => $now, 'devices' => $deviceRows, 'levels' => null, 'energy' => null];

        $owned = [];
        $keptOn = $this->keptOn === null ? [] : array_fill_keys(($this->keptOn)($now), true);
        $decisions = [];
        foreach ($rules as $rule) {
            $zones = $this->condition($rule, $context);
            if ($zones === null) {
                continue;
            }
            // CR-003: a charger running on the place's own surplus solar is not on the grid's carbon.
            $onSolar = $rule['action_key'] === 'PAUSE_EV_CHARGERS' ? array_flip($this->energyZones($context, 'surplus_covers_chargers')) : [];
            foreach ($this->intents($rule['action_key'], $deviceRows, $zones) as [$id, $to]) {
                if (isset($onSolar[(int) $byId[$id]['zone_id']])) {
                    continue;
                }
                if (isset($owned[$id])) {
                    continue; // a rule with a better priority number already decided this device
                }
                if ($to === 'OFF' && isset($keptOn[$id])) {
                    continue; // its schedule keeps it on now
                }
                $owned[$id] = true;
                $d = $this->decide($rule, $byId[$id], $to, $simTime, $now);
                if ($d !== null) {
                    $decisions[] = $d;
                    $byId[$id]['state'] = $d['outcome'] === 'APPLIED' ? $to : $byId[$id]['state'];
                }
            }
        }
        return $decisions;
    }

    /**
     * Whether the rule's condition holds now. Null: it does not. Otherwise the zones it holds
     * for (null entry list means "everywhere" for the global conditions).
     *
     * @param array<string, mixed> $rule
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null} $context
     * @return list<int>|true|null
     */
    private function condition(array $rule, array &$context): array|bool|null
    {
        switch ($rule['condition_key']) {
            case 'CARBON_HIGH':
                return $this->levels($context)['carbon'] === 'HIGH' ? true : null;
            case 'SOLAR_HIGH':
                return $this->levels($context)['solar'] === 'HIGH' ? true : null;
            case 'CARBON_NOT_HIGH':
                // UNKNOWN (no data) is not "not high": nothing is resumed on a guess (SCRUM-90)
                return in_array($this->levels($context)['carbon'], ['LOW', 'MEDIUM'], true) ? true : null;
            case 'ZONE_OCCUPIED_AND_HOT':
                $temperature = $this->levels($context)['temperature_c'];
                if ($temperature === null || $temperature < self::HOT_C) {
                    return null;
                }
                $zones = $this->rules->occupiedZoneIds($context['now']);
                return $zones === [] ? null : $zones;
            case 'ZONE_EMPTY':
                $zones = [];
                foreach ($this->rules->zoneIds() as $zoneId) {
                    $since = $this->rules->emptySince($zoneId, $context['now']);
                    if ($since === null) {
                        continue;
                    }
                    $minutes = (strtotime($context['now']) - strtotime($since)) / 60;
                    if ($minutes >= $rule['grace_minutes']) {
                        $zones[] = $zoneId;
                    }
                }
                return $zones === [] ? null : $zones;
            case 'ZONE_OCCUPIED':
                $zones = $this->rules->occupiedZoneIds($context['now']);
                return $zones === [] ? null : $zones;
            case 'SOLAR_SURPLUS':
                $zones = $this->energyZones($context, 'surplus_covers_chargers');
                return $zones === [] ? null : $zones;
            case 'PEAK_OVER_LIMIT':
                $zones = $this->energyZones($context, 'peak_over_limit');
                return $zones === [] ? null : $zones;
            default:
                return null;
        }
    }

    /**
     * The rooms of the places where $flag holds now (CR-003), read once per run.
     *
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null} $context
     * @return list<int>
     */
    private function energyZones(array &$context, string $flag): array
    {
        if ($this->energy === null) {
            return [];
        }
        $context['energy'] ??= ($this->energy)($context['now']);
        $zones = [];
        foreach ($context['energy'] as $site) {
            if ($site[$flag]) {
                array_push($zones, ...$site['zones']);
            }
        }
        return $zones;
    }

    /**
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null} $context
     * @return array{carbon: string, solar: string, temperature_c: float|null} read once per run, with the dashboard's thresholds.
     * A value the scenario sets at this simulated time wins over the live cache (SCRUM-89).
     */
    private function levels(array &$context): array
    {
        if ($context['levels'] === null) {
            $cache = $this->dashboard->externalCache();
            $scenario = $this->scenarioLevels === null ? ['carbon' => null, 'solar' => null] : ($this->scenarioLevels)($context['now']);
            $carbon = DashboardService::carbonLevel(
                $scenario['carbon'] ?? DashboardService::carbonIntensity($cache['CARBON']['payload'] ?? null)
            );
            $solar = DashboardService::solarLevel(
                $scenario['solar'] ?? DashboardService::weather($cache['WEATHER']['payload'] ?? null)['solar_w_m2']
            );
            $context['levels'] = [
                'carbon' => $carbon,
                'solar' => $solar,
                'temperature_c' => DashboardService::weather($cache['WEATHER']['payload'] ?? null)['temperature_c'],
            ];
        }
        return $context['levels'];
    }

    /**
     * What the action wants: device id and the state it should be in.
     *
     * @param list<array<string, mixed>> $devices
     * @param list<int>|true $zones
     * @return list<array{0: int, 1: string}>
     */
    private function intents(string $action, array $devices, array|bool $zones): array
    {
        $out = [];
        foreach ($devices as $d) {
            $id = (int) $d['id'];
            $want = match ($action) {
                'PAUSE_EV_CHARGERS' => $d['category'] === 'EV_CHARGER' ? 'PAUSED' : null,
                'LIGHTS_OFF' => $d['category'] === 'LIGHTING' && is_array($zones) && in_array((int) $d['zone_id'], $zones, true) ? 'OFF' : null,
                // SCRUM-77: only lights a rule switched off; a person's OFF is never undone
                // A light that automation switched off (a rule, or a schedule at its off time, SCRUM-121)
                // comes back on; one a person switched off stays off.
                'LIGHTS_ON_OCCUPIED' => $d['category'] === 'LIGHTING' && $d['state'] === 'OFF'
                    && is_array($zones) && in_array((int) $d['zone_id'], $zones, true)
                    && in_array($this->rules->lastChangeSource($id), ['RULE', 'SCHEDULE'], true) ? 'ON' : null,
                'START_DEFERRED_LOADS' => in_array($d['state'], ['PAUSED', 'THROTTLED'], true) ? 'ON' : null,
                'RAISE_AC_SETPOINT_2C' => $d['category'] === 'HVAC' && $d['state'] === 'ON' ? 'SETPOINT' : null,
                // SCRUM-90 comfort rules: only what a rule did is undone
                'RESUME_EV_CHARGERS' => $d['category'] === 'EV_CHARGER' && in_array($d['state'], ['PAUSED', 'THROTTLED'], true)
                    && $this->rules->lastChangeSource($id) === 'RULE' ? 'ON' : null,
                'RESTORE_AC_SETPOINT' => $d['category'] === 'HVAC'
                    && (float) ($d['setpoint_c'] ?? self::SETPOINT_NORMAL_C) > self::SETPOINT_NORMAL_C
                    && $this->rules->lastSetpointSource($id) === 'RULE' ? 'SETPOINT_RESTORE' : null,
                'AC_ON_OCCUPIED' => $d['category'] === 'HVAC' && $d['state'] === 'OFF'
                    && is_array($zones) && in_array((int) $d['zone_id'], $zones, true) ? 'ON' : null,
                // CR-003: only chargers a rule paused run on surplus solar; a person's pause stands.
                'RUN_ON_SURPLUS_SOLAR' => $d['category'] === 'EV_CHARGER' && in_array($d['state'], ['PAUSED', 'THROTTLED'], true)
                    && is_array($zones) && in_array((int) $d['zone_id'], $zones, true)
                    && $this->rules->lastChangeSource($id) === 'RULE' ? 'ON' : null,
                'PAUSE_EV_AT_PEAK' => $d['category'] === 'EV_CHARGER'
                    && is_array($zones) && in_array((int) $d['zone_id'], $zones, true) ? 'PAUSED' : null,
                default => null,
            };
            if ($want !== null) {
                $out[] = [$id, $want];
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $device
     * @return array<string, mixed>|null a decision worth reporting, or null for "nothing to do"
     */
    private function decide(array $rule, array $device, string $to, DateTimeImmutable $simTime, string $now): ?array
    {
        $id = (int) $device['id'];
        $base = [
            'rule_id' => $rule['id'], 'rule' => $rule['name'], 'device_id' => $id, 'device' => $device['name'], 'time' => $simTime->format('H:i'),
            'comfort' => in_array($rule['action_key'], self::COMFORT_ACTIONS, true),
        ];

        if ($to === 'SETPOINT_RESTORE') {
            if ((bool) $device['safety_critical']
                || ($device['override_until'] !== null && (string) $device['override_until'] > $now)) {
                return null;
            }
            $current = (float) $device['setpoint_c'];
            if (!$this->devices->restoreSetpoint($id, self::SETPOINT_NORMAL_C, (int) $rule['id'], $now)) {
                return null;
            }
            return $base + [
                'from' => $device['state'],
                'to' => $device['state'],
                'setpoint_from' => $current,
                'setpoint_to' => self::SETPOINT_NORMAL_C,
                'outcome' => 'APPLIED',
            ];
        }
        if ($to === 'SETPOINT') {
            if ((bool) $device['safety_critical']) {
                if ($this->onSafetyBlocked !== null) {
                    ($this->onSafetyBlocked)($id, $rule['name'], $simTime);
                }
                return $base + ['from' => $device['state'], 'to' => $device['state'], 'outcome' => 'BLOCKED_SAFETY'];
            }
            if ($device['override_until'] !== null && (string) $device['override_until'] > $now) {
                return null; // a person set this device by hand; leave it alone
            }
            $current = isset($device['setpoint_c']) ? (float) $device['setpoint_c'] : self::SETPOINT_NORMAL_C;
            $next = self::SETPOINT_NORMAL_C + self::SETPOINT_RAISE_C;
            if ($device['state'] !== 'ON' || $current >= $next) {
                return null;
            }
            if (!$this->devices->raiseSetpoint($id, self::SETPOINT_RAISE_C, $next, (int) $rule['id'], $now)) {
                return null;
            }
            return $base + [
                'from' => $device['state'],
                'to' => $device['state'],
                'setpoint_from' => $current,
                'setpoint_to' => $next,
                'outcome' => 'APPLIED',
            ];
        }
        $from = (string) $device['state'];
        if ($from === $to) {
            return null;
        }
        if ((bool) $device['safety_critical'] && $to !== 'ON') {
            if ($this->onSafetyBlocked !== null) {
                ($this->onSafetyBlocked)($id, $rule['name'], $simTime);
            }
            return $base + ['from' => $from, 'to' => $to, 'outcome' => 'BLOCKED_SAFETY'];
        }
        if ($device['override_until'] !== null && (string) $device['override_until'] > $now) {
            return null; // a manual switch beats the rules until override_until
        }
        try {
            $this->machine->assertAllowed($device, $to, 'RULE');
        } catch (ConflictException) {
            return null; // refused and logged by the state machine
        }
        if (!$this->devices->changeState($id, $from, $to, 'RULE', null, null, false, $rule['id'], $now)) {
            return null; // the device changed under us
        }
        return $base + ['from' => $from, 'to' => $to, 'outcome' => 'APPLIED'];
    }
}
