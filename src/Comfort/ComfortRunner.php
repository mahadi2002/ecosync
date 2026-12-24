<?php
declare(strict_types=1);

namespace App\Comfort;

use App\Exceptions\ConflictException;
use App\Repositories\ClimateRepository;
use App\Repositories\ComfortRepository;
use App\Repositories\DeviceStateRepository;
use App\Repositories\RuleEngineRepository;
use App\Repositories\SettingsRepository;
use App\Services\DeviceStateMachine;
use Closure;
use DateTimeImmutable;

/**
 * Comfort rules on room temperature (SCRUM-123). Runs once per tick, after the schedules and before the rules.
 *
 * For each zone with a fresh temperature (at most an hour old) and comfort on:
 *  - occupied and above hot_c: its fans go on; at hot_c + 2 its ACs go on too ("fans first, then the AC");
 *  - occupied and below cold_c: its heaters go on;
 *  - a device a comfort rule switched on goes off again once it is no longer needed: the reading is back
 *    to normal (1 degree inside the threshold, so it does not flap at the edge), the room is empty, or the
 *    reading is stale. Only what a comfort rule did is undone; a person's change never is.
 * Nothing is switched on in an empty room. A device switched by hand (override_until later than now) and
 * a device a schedule keeps on at that moment are left alone. Every change goes through DeviceStateMachine
 * (a safety-critical device is never switched off) and is logged as source COMFORT with the reason, for
 * the activity feed.
 */
final class ComfortRunner
{
    /** Cool with the AC this many degrees above hot_c (fans start at hot_c). */
    public const AC_EXTRA_C = 2.0;
    /** Keep a device on until the reading is this far back inside the threshold. */
    public const HYSTERESIS_C = 1.0;
    public const DEFAULT_HOT_C = 29.0;
    public const DEFAULT_COLD_C = 18.0;

    private readonly DeviceStateMachine $machine;

    /** @param (Closure(string): list<int>)|null $scheduleKeptOn devices a schedule keeps on at a moment (SCRUM-121) */
    public function __construct(
        private readonly ComfortRepository $comfort,
        private readonly ClimateRepository $climate,
        private readonly RuleEngineRepository $rules,
        private readonly SettingsRepository $settings,
        private readonly DeviceStateRepository $states,
        private readonly ?Closure $scheduleKeptOn = null,
        ?DeviceStateMachine $machine = null,
    ) {
        $this->machine = $machine ?? new DeviceStateMachine();
    }

    /** @return list<array<string, mixed>> the changes made, in the shape of the rule decisions */
    public function run(DateTimeImmutable $simTime): array
    {
        $now = $simTime->format('Y-m-d H:i:s');
        $decisions = [];
        foreach ($this->plan($now)['changes'] as [$d, $to, $reason]) {
            if ($d['override_until'] !== null && $d['override_until'] > $now) {
                continue; // a person switched it by hand: the manual change wins until then
            }
            try {
                $this->machine->assertAllowed($d, $to, 'COMFORT');
            } catch (ConflictException) {
                continue; // refused and logged by the state machine
            }
            if (!$this->states->changeState($d['id'], $d['state'], $to, 'COMFORT', null, null, false, null, $now, $reason)) {
                continue;
            }
            $decisions[] = [
                'rule_id' => null, 'rule' => 'Comfort', 'device_id' => $d['id'], 'device' => $d['name'],
                'time' => $simTime->format('H:i'), 'from' => $d['state'], 'to' => $to, 'outcome' => 'APPLIED',
                'comfort' => true, 'reason' => $reason,
            ];
        }
        return $decisions;
    }

    /**
     * Devices a comfort rule wants on at $now. The rules leave them alone in the same tick.
     *
     * @return list<int>
     */
    public function keptOnAt(string $now): array
    {
        return $this->plan($now)['owned'];
    }

    /**
     * @return array{changes: list<array{0: array{id: int, name: string, category: string, state: string, safety_critical: int, override_until: ?string, zone_id: int, zone: string, last_source: ?string, cools_equipment: bool}, 1: string, 2: string}>, owned: list<int>}
     */
    private function plan(string $now): array
    {
        $settings = $this->settings->all();
        $defaultHot = is_numeric($settings['comfort_hot_c'] ?? null) ? (float) $settings['comfort_hot_c'] : self::DEFAULT_HOT_C;
        $defaultCold = is_numeric($settings['comfort_cold_c'] ?? null) ? (float) $settings['comfort_cold_c'] : self::DEFAULT_COLD_C;
        $own = $this->comfort->thresholds();
        $climate = $this->climate->latest($now);
        $occupied = array_fill_keys($this->rules->occupiedZoneIds($now), true);
        $scheduled = $this->scheduleKeptOn === null ? [] : array_fill_keys(($this->scheduleKeptOn)($now), true);

        $changes = [];
        $owned = [];
        foreach ($this->comfort->devices() as $d) {
            if (isset($scheduled[$d['id']])) {
                continue; // SCRUM-121: the schedule keeps it on
            }
            $zone = $d['zone_id'];
            $cfg = $own[$zone] ?? ['hot_c' => $defaultHot, 'cold_c' => $defaultCold, 'enabled' => true];
            $t = $cfg['enabled'] ? ($climate[$zone]['temperature_c'] ?? null) : null;
            $isOccupied = isset($occupied[$zone]);

            [$needOn, $keepOn, $why] = match ($d['category']) {
                'FAN' => [
                    $t !== null && $t > $cfg['hot_c'],
                    $t !== null && $t > $cfg['hot_c'] - self::HYSTERESIS_C,
                    sprintf('above %s °C', self::deg($cfg['hot_c'])),
                ],
                'HVAC' => [
                    $t !== null && $t >= $cfg['hot_c'] + self::AC_EXTRA_C,
                    $t !== null && $t > $cfg['hot_c'] + self::AC_EXTRA_C - self::HYSTERESIS_C,
                    sprintf('%s °C or more', self::deg($cfg['hot_c'] + self::AC_EXTRA_C)),
                ],
                default => [ // HEATER
                    $t !== null && $t < $cfg['cold_c'],
                    $t !== null && $t < $cfg['cold_c'] + self::HYSTERESIS_C,
                    sprintf('below %s °C', self::deg($cfg['cold_c'])),
                ],
            };
            $needOn = $needOn && $isOccupied;
            $keepOn = $keepOn && $isOccupied;
            $byComfort = $d['last_source'] === 'COMFORT';

            if ($needOn) {
                $owned[] = $d['id'];
                if ($d['state'] === 'OFF') {
                    $changes[] = [$d, 'ON', sprintf('%s is %s °C, %s', $d['zone'], self::deg((float) $t), $why)];
                }
            } elseif ($byComfort && $d['state'] === 'ON') {
                if ($keepOn || $d['cools_equipment']) { // a running server rack needs its AC, people or not
                    $owned[] = $d['id'];
                } else {
                    $changes[] = [$d, 'OFF', match (true) {
                        $t === null => "no recent temperature reading for {$d['zone']}",
                        !$isOccupied => "{$d['zone']} is empty",
                        default => sprintf('%s is back to %s °C', $d['zone'], self::deg($t)),
                    }];
                }
            }
        }
        return ['changes' => $changes, 'owned' => $owned];
    }

    private static function deg(float $c): string
    {
        return number_format($c, 1, '.', '');
    }
}
