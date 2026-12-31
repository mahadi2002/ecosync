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
 *     in the wanted state, so a lower-priority rule cannot undo it now or on the next tick. A setpoint
 *     and an on/off state are owned apart: raising an AC's setpoint does not keep that AC on.
 *  3. A device with override_until later than the simulated time is left alone.
 *  4. A device a schedule keeps ON at this moment ($keptOn, SCRUM-121) is never switched OFF by a
 *     rule. Other actions still apply to it: an EV charger is still paused at high carbon.
 *  5. A charger that must charge now to be ready by its time ($mustCharge, App\Charging) is never paused.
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
 * Empty rooms: AC_OFF_EMPTY switches off the ACs of a room that was empty for the rule's grace minutes, and
 * AC_ON_RETURN switches back on, when people are there again, only the ACs a rule switched off. An AC a person, a
 * schedule or a comfort setting left off stays off. The two act on empty and on occupied rooms, never on the
 * same room at once, and the grace minutes stand between them, so an AC does not flap. The ACs of a room with a
 * running server rack (a large safety-critical IT device) stay on: the rack needs them.
 *
 * Own rules: every other place has its own list (rules.site_id), which acts on that place only, and in the live tick only
 * while its owner lets the rules run (RuleEngineRepository, $allPlaces). Such a rule may keep to one room, to a time of day,
 * and with TURN_OFF and TURN_ON to one kind of device or one device. TURN_ON never undoes what a person switched off.
 * The solar and peak conditions of CR-003 use each place's own flow, and high
 * solar starts delayed loads only in a place that has solar panels.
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
     * Actions that give back comfort rather than save (rules 5 to 8, and the AC that comes back on). In the savings split their
     * effect is netted into the saving rule that changed the same device (SCRUM-90).
     */
    public const COMFORT_ACTIONS = ['LIGHTS_ON_OCCUPIED', 'RESUME_EV_CHARGERS', 'RESTORE_AC_SETPOINT', 'AC_ON_OCCUPIED', 'AC_ON_RETURN'];
    /** Actions on an AC's setpoint; every other action is on the device's state. */
    private const SETPOINT_ACTIONS = ['RAISE_AC_SETPOINT_2C', 'RESTORE_AC_SETPOINT'];

    private readonly DeviceStateMachine $machine;

    /**
     * @param (Closure(int, string, DateTimeImmutable): void)|null $onSafetyBlocked deviceId, ruleName, simTime
     * @param (Closure(string): array{carbon: int|null, solar: float|null})|null $scenarioLevels
     *        carbon and solar the scenario sets at a simulated time (SCRUM-89); they win over the live cache
     * @param (Closure(string): list<int>)|null $keptOn device ids a schedule keeps ON at a simulated time
     *        (Y-m-d H:i:s): no rule switches them OFF then (SCRUM-121)
     * @param (Closure(string): array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>)|null $energy
     *        each place's solar surplus and peak state at a simulated time (CR-003)
     * @param (Closure(string): list<int>)|null $mustCharge charger ids that must charge now to be ready by their time: no rule pauses them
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
        private readonly ?Closure $mustCharge = null,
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
        $context = ['now' => $now, 'devices' => $deviceRows, 'levels' => null, 'energy' => null, 'empty_minutes' => [], 'occupied' => null, 'empty' => null];

        $owned = ['state' => [], 'setpoint' => []];
        $keptOn = $this->keptOn === null ? [] : array_fill_keys(($this->keptOn)($now), true);
        $mustCharge = $this->mustCharge === null ? [] : array_fill_keys(($this->mustCharge)($now), true);
        $decisions = [];
        foreach ($rules as $rule) {
            if (!self::isTime($rule['from_time'] ?? null, $rule['to_time'] ?? null, substr($now, 11, 5))) {
                continue;
            }
            $zones = $this->condition($rule, $context);
            if ($zones === null) {
                continue;
            }
            // CR-003: a charger running on the place's own surplus solar is not on the grid's carbon.
            $onSolar = $rule['action_key'] === 'PAUSE_EV_CHARGERS' ? array_flip($this->energyZones($context, 'surplus_covers_chargers')) : [];
            $what = in_array($rule['action_key'], self::SETPOINT_ACTIONS, true) ? 'setpoint' : 'state';
            $rows = array_values(array_filter($deviceRows, static fn (array $d): bool => self::isFor($rule, $d, $zones)));
            foreach ($this->intents($rule['action_key'], $rows, $zones) as [$id, $to]) {
                if (isset($onSolar[(int) $byId[$id]['zone_id']])) {
                    continue;
                }
                if ($rule['condition_key'] === 'SOLAR_HIGH' && (int) ($byId[$id]['own_solar'] ?? 1) === 0) {
                    continue; // high solar says nothing about a place without solar panels
                }
                if (isset($owned[$what][$id])) {
                    continue; // a rule with a better priority number already decided this device
                }
                if (($to === 'OFF' && isset($keptOn[$id])) || ($to === 'PAUSED' && isset($mustCharge[$id]))) {
                    continue; // its schedule keeps it on now, or the car would not be ready in time
                }
                $owned[$what][$id] = true;
                if ($to === 'HOLD') {
                    continue; // already as the rule wants it: nothing to do, but no lower rule may undo it
                }
                $d = $this->decide($rule, $byId[$id], $to, $simTime, $now, $context);
                if ($d !== null) {
                    $decisions[] = $d;
                    $byId[$id]['state'] = $d['outcome'] === 'APPLIED' ? $d['to'] : $byId[$id]['state']; // a setpoint change keeps the state
                }
            }
        }
        return $decisions;
    }

    /**
     * Whether the rule may act on the device at all: it is in the rule's place, room and kind.
     *
     * @param array<string, mixed> $rule
     * @param array<string, mixed> $device
     * @param list<int>|true $zones the rooms where the condition holds
     */
    private static function isFor(array $rule, array $device, array|bool $zones): bool
    {
        $site = $rule['site_id'] ?? null;
        if ($site !== (isset($device['rule_site']) ? (int) $device['rule_site'] : null)) {
            return false;
        }
        return $site === null || (
            ($rule['zone_id'] === null || $rule['zone_id'] === (int) $device['zone_id'])
            && ($rule['target_category'] === null || $rule['target_category'] === $device['category'])
            && ($rule['target_device_id'] === null || $rule['target_device_id'] === (int) $device['id'])
            && ($zones === true || in_array((int) $device['zone_id'], (array) $zones, true))
        );
    }

    /** Whether $time (HH:MM) is from $from until $to; $to before $from is the next morning. No times: always. */
    public static function isTime(?string $from, ?string $to, string $time): bool
    {
        if ($from === null || $to === null) {
            return true;
        }
        return $from < $to ? $time >= $from && $time < $to : $time >= $from || $time < $to;
    }

    /**
     * Whether the rule's condition holds now. Null: it does not. Otherwise the zones it holds
     * for (null entry list means "everywhere" for the global conditions).
     *
     * @param array<string, mixed> $rule
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null, carbon_g: int|null, solar_w: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null, empty_minutes: array<int, int>, occupied: list<int>|null, empty: array<int, string>|null} $context
     * @return list<int>|true|null
     */
    private function condition(array $rule, array &$context): array|bool|null
    {
        switch ($rule['condition_key']) {
            case 'ALWAYS': // at the rule's times (isTime)
                return true;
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
                $zones = $context['occupied'] ??= $this->rules->occupiedZoneIds($context['now']);
                return $zones === [] ? null : $zones;
            case 'ZONE_EMPTY':
                $zones = [];
                foreach (($context['empty'] ??= $this->rules->emptySince($context['now'])) as $zoneId => $since) {
                    $minutes = (strtotime($context['now']) - strtotime($since)) / 60;
                    if ($minutes >= $rule['grace_minutes']) {
                        $zones[] = $zoneId;
                        $context['empty_minutes'][$zoneId] = (int) $minutes;
                    }
                }
                return $zones === [] ? null : $zones;
            case 'ZONE_OCCUPIED':
                $zones = $context['occupied'] ??= $this->rules->occupiedZoneIds($context['now']);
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
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null, carbon_g: int|null, solar_w: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null, empty_minutes: array<int, int>, occupied: list<int>|null, empty: array<int, string>|null} $context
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
     * @param array{now: string, devices: list<array<string, mixed>>, levels: array{carbon: string, solar: string, temperature_c: float|null, carbon_g: int|null, solar_w: float|null}|null, energy: array<int, array{zones: list<int>, surplus_covers_chargers: bool, peak_over_limit: bool}>|null, empty_minutes: array<int, int>, occupied: list<int>|null, empty: array<int, string>|null} $context
     * @return array{carbon: string, solar: string, temperature_c: float|null, carbon_g: int|null, solar_w: float|null} read once per run, with the dashboard's thresholds.
     * A value the scenario sets at this simulated time wins over the live cache (SCRUM-89).
     */
    private function levels(array &$context): array
    {
        if ($context['levels'] === null) {
            $cache = $this->dashboard->externalCache();
            $scenario = $this->scenarioLevels === null ? ['carbon' => null, 'solar' => null] : ($this->scenarioLevels)($context['now']);
            $weather = DashboardService::weather($cache['WEATHER']['payload'] ?? null);
            $carbon = $scenario['carbon'] ?? DashboardService::carbonIntensity($cache['CARBON']['payload'] ?? null);
            $solar = $scenario['solar'] ?? $weather['solar_w_m2'];
            $context['levels'] = [
                'carbon' => DashboardService::carbonLevel($carbon),
                'solar' => DashboardService::solarLevel($solar),
                'temperature_c' => $weather['temperature_c'],
                'carbon_g' => $carbon,
                'solar_w' => $solar,
            ];
        }
        return $context['levels'];
    }

    /**
     * What the action wants: device id and the state it should be in. A device that is already so is listed too
     * (HOLD, or its own state), because the rule owns it. A device the action would not touch (a light a person
     * switched off, a setpoint a person raised) is left out.
     *
     * @param list<array<string, mixed>> $devices
     * @param list<int>|true $zones
     * @return list<array{0: int, 1: string}>
     */
    private function intents(string $action, array $devices, array|bool $zones): array
    {
        $out = [];
        $inZones = is_array($zones) ? array_flip($zones) : [];
        foreach ($devices as $d) {
            $id = (int) $d['id'];
            $here = isset($inZones[(int) $d['zone_id']]);
            $isLight = $d['category'] === 'LIGHTING';
            $isAc = $d['category'] === 'HVAC';
            $isCharger = $d['category'] === 'EV_CHARGER';
            $isDelayed = in_array($d['state'], ['PAUSED', 'THROTTLED'], true);
            $want = match ($action) {
                // A charger that is OFF draws nothing, which is all a pause wants (audit A-12)
                'PAUSE_EV_CHARGERS' => $isCharger ? ($d['state'] === 'OFF' ? 'HOLD' : 'PAUSED') : null,
                'LIGHTS_OFF' => $isLight && $here ? 'OFF' : null,
                // SCRUM-77: only lights a rule switched off; a person's OFF is never undone
                // A light that automation switched off (a rule, or a schedule at its off time, SCRUM-121)
                // comes back on; one a person switched off stays off.
                'LIGHTS_ON_OCCUPIED' => $isLight && $here && ($d['state'] === 'ON'
                    || in_array($this->rules->lastChangeSource($id), ['RULE', 'SCHEDULE'], true)) ? 'ON' : null,
                'START_DEFERRED_LOADS' => $isDelayed || ($isCharger && $d['state'] === 'ON') ? 'ON' : null,
                'RAISE_AC_SETPOINT_2C' => $isAc && $d['state'] === 'ON' ? 'SETPOINT' : null,
                // SCRUM-90 comfort rules: only what a rule did is undone
                'RESUME_EV_CHARGERS' => $isCharger && ($d['state'] === 'ON'
                    || ($isDelayed && $this->rules->lastChangeSource($id) === 'RULE')) ? 'ON' : null,
                'RESTORE_AC_SETPOINT' => match (true) {
                    !$isAc => null,
                    (float) ($d['setpoint_c'] ?? self::SETPOINT_NORMAL_C) <= self::SETPOINT_NORMAL_C => 'HOLD',
                    $this->rules->lastSetpointSource($id) === 'RULE' => 'SETPOINT_RESTORE',
                    default => null,
                },
                'AC_ON_OCCUPIED' => $isAc && $here ? 'ON' : null,
                // An AC that cools a running server rack stays on, people or not, and one a rule had switched off
                // comes back when the rack starts
                'AC_OFF_EMPTY' => match (true) {
                    !$isAc || !$here => null,
                    (int) ($d['cools_equipment'] ?? 0) === 0 => 'OFF',
                    $d['state'] === 'OFF' && $this->rules->lastChangeSource($id) === 'RULE' => 'ON',
                    default => null,
                },
                // Only an AC a rule switched off (the empty-room rule is the only one that does)
                'AC_ON_RETURN' => $isAc && $here
                    && ($d['state'] === 'ON' || $this->rules->lastChangeSource($id) === 'RULE') ? 'ON' : null,
                // CR-003: only chargers a rule paused run on surplus solar; a person's pause stands.
                'RUN_ON_SURPLUS_SOLAR' => $isCharger && $here && ($d['state'] === 'ON'
                    || ($isDelayed && $this->rules->lastChangeSource($id) === 'RULE')) ? 'ON' : null,
                // An owner's own rule: a charger is paused rather than switched off, and the AC of a running server stays on
                'TURN_OFF' => match (true) {
                    $isCharger => $d['state'] === 'ON' ? 'PAUSED' : 'HOLD',
                    $isAc && (int) ($d['cools_equipment'] ?? 0) === 1 => 'HOLD',
                    default => 'OFF',
                },
                'TURN_ON' => $d['state'] === 'ON' || $this->rules->lastChangeSource($id) !== 'MANUAL' ? 'ON' : null,
                'PAUSE_EV_AT_PEAK' => $isCharger && $here ? ($d['state'] === 'OFF' ? 'HOLD' : 'PAUSED') : null,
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
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null a decision worth reporting, or null for "nothing to do"
     */
    private function decide(array $rule, array $device, string $to, DateTimeImmutable $simTime, string $now, array $context): ?array
    {
        $id = (int) $device['id'];
        $base = [
            'rule_id' => $rule['id'], 'rule' => $rule['name'], 'device_id' => $id, 'device' => $device['name'], 'time' => $simTime->format('H:i'),
            'comfort' => in_array($rule['action_key'], self::COMFORT_ACTIONS, true),
        ];

        $why = $rule['action_key'] === 'AC_OFF_EMPTY' && $to === 'ON'
            ? 'a server is running in ' . ($device['zone'] ?? 'the room')
            : ($rule['condition_key'] === 'ALWAYS' ? "it was between {$rule['from_time']} and {$rule['to_time']}" : self::why($rule['condition_key'], $device, $context));
        if ($to === 'SETPOINT_RESTORE') {
            if ((bool) $device['safety_critical']
                || ($device['override_until'] !== null && (string) $device['override_until'] > $now)) {
                return null;
            }
            $current = (float) $device['setpoint_c'];
            if (!$this->devices->restoreSetpoint($id, self::SETPOINT_NORMAL_C, (int) $rule['id'], $now, self::setpointReason(self::SETPOINT_NORMAL_C, $why))) {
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
            if (!$this->devices->raiseSetpoint($id, self::SETPOINT_RAISE_C, $next, (int) $rule['id'], $now, self::setpointReason(min($next, $current + self::SETPOINT_RAISE_C), $why))) {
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
        if (!$this->devices->changeState($id, $from, $to, 'RULE', null, null, false, $rule['id'], $now, $why)) {
            return null; // the device changed under us
        }
        return $base + ['from' => $from, 'to' => $to, 'outcome' => 'APPLIED'];
    }

    /**
     * Why the rule acts on this device, for the activity feed (audit J-6). Only values the rule itself read; null for a
     * condition without words here.
     *
     * @param array<string, mixed> $device
     * @param array<string, mixed> $context
     */
    private static function why(string $condition, array $device, array $context): ?string
    {
        $room = (string) ($device['zone'] ?? 'the room');
        $levels = $context['levels'] ?? [];
        $carbon = isset($levels['carbon_g']) ? " at {$levels['carbon_g']} g/kWh" : '';
        return match ($condition) {
            'CARBON_HIGH' => "grid carbon was high$carbon",
            'CARBON_NOT_HIGH' => "grid carbon was not high$carbon",
            'SOLAR_HIGH' => sprintf('solar was high at %.0f W/m²', (float) ($levels['solar_w'] ?? 0.0)),
            'ZONE_EMPTY' => "$room was empty for " . self::duration($context['empty_minutes'][(int) $device['zone_id']] ?? 0),
            'ZONE_OCCUPIED' => "$room was in use",
            'ZONE_OCCUPIED_AND_HOT' => sprintf('%s was in use and it was %.1f °C outside', $room, (float) ($levels['temperature_c'] ?? 0.0)),
            'SOLAR_SURPLUS' => 'the solar panels gave enough to run the EV chargers',
            'PEAK_OVER_LIMIT' => 'in the peak hours the place would have taken more from the grid than its limit',
            default => null,
        };
    }

    private static function setpointReason(float $celsius, ?string $why): string
    {
        return sprintf('was set to %.0f °C', $celsius) . ($why === null ? '' : " because $why");
    }

    private static function duration(int $minutes): string
    {
        $count = static fn (int $n, string $unit): string => "$n $unit" . ($n === 1 ? '' : 's');
        if ($minutes < 120) {
            return $count($minutes, 'minute');
        }
        return $minutes < 2880 ? $count(intdiv($minutes, 60), 'hour') : $count(intdiv($minutes, 1440), 'day');
    }
}
