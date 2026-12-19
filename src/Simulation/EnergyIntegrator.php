<?php
declare(strict_types=1);

namespace App\Simulation;

/**
 * Turns one simulated day of readings and state changes into kWh (FR-16).
 * Pure maths, no database, so it is unit-tested on its own.
 *
 * How a device's draw is counted:
 * - A reading holds from its second until that device's next reading or the end of the day.
 * - Before its first reading a device draws nothing.
 * - While the device is OFF or PAUSED it draws nothing. When it goes ON again the last
 *   reading counts again (the engine stores no readings while a device is off, so the
 *   last one before it went off is the best value there is).
 * - While THROTTLED it draws half of its reading. Only EV chargers can be THROTTLED or
 *   PAUSED (chk_devices_ev_states). Half is an estimate: the schema stores no charging
 *   rate, and a throttled charger still draws, only less.
 * - For HVAC devices above 24.0 C setpoint, load is reduced by 6% per C (floored at 0.0).
 *
 * kgCo2ByDevice() counts the same draw again, each second weighted by the grid carbon in force
 * then, so a kWh used at 680 g/kWh weighs more than one used at 550 g/kWh.
 */
final class EnergyIntegrator
{
    public const DAY_END_SECOND = 86_400;
    public const HVAC_BASE_SETPOINT_C = 24.0;
    public const HVAC_REDUCTION_PER_C = 0.06;

    /** Share of the reading a device draws in each state. */
    private const STATE_FACTOR = [
        'ON' => 1.0,
        'THROTTLED' => 0.5,
        'OFF' => 0.0,
        'PAUSED' => 0.0,
    ];

    /**
     * @param list<array{device_id: int, second: int, watts: float}> $readings
     * @param list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: ?float}> $changes
     * @param array<int, string> $initialStates device id => state at 00:00; a device not listed starts ON
     */
    public static function kwh(array $readings, array $changes, array $initialStates = [], int $dayEnd = self::DAY_END_SECOND): float
    {
        return array_sum(self::kwhByDevice($readings, $changes, $initialStates, $dayEnd));
    }

    /**
     * The same as kwh(), per device (SCRUM-78: the savings split per rule needs it).
     *
     * @param list<array{device_id: int, second: int, watts: float}> $readings
     * @param list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: ?float}> $changes
     * @param array<int, string> $initialStates
     * @return array<int, float> device id => kWh; devices with no reading or change are left out
     */
    public static function kwhByDevice(array $readings, array $changes, array $initialStates = [], int $dayEnd = self::DAY_END_SECOND): array
    {
        $kwh = [];
        $seconds = static fn (int $from, int $to): float => (float) ($to - $from);
        foreach (self::byDevice($readings, $changes) as $deviceId => $events) {
            $kwh[$deviceId] = self::deviceWattSeconds($events, $initialStates[$deviceId] ?? 'ON', $dayEnd, $seconds) / 3_600_000;
        }
        return $kwh;
    }

    /**
     * kg CO2 per device: the same draw as kwhByDevice(), each second weighted by the grid carbon
     * in force at that second.
     *
     * @param list<array{device_id: int, second: int, watts: float}> $readings
     * @param list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: ?float}> $changes
     * @param array<int, string> $initialStates
     * @param array<int, float> $carbonFrom second of the day => kg CO2 per kWh from that second until the next entry
     * @param float $kgPerKwhBefore kg CO2 per kWh before the first entry (or all day when there is none)
     * @return array<int, float> device id => kg CO2; devices with no reading or change are left out
     */
    public static function kgCo2ByDevice(
        array $readings,
        array $changes,
        array $initialStates,
        array $carbonFrom,
        float $kgPerKwhBefore,
        int $dayEnd = self::DAY_END_SECOND,
    ): array {
        ksort($carbonFrom);
        $weighted = static function (int $from, int $to) use ($carbonFrom, $kgPerKwhBefore): float {
            $sum = 0.0;
            $rate = $kgPerKwhBefore;
            $at = $from;
            foreach ($carbonFrom as $second => $next) {
                if ($second >= $to) {
                    break;
                }
                if ($second > $at) {
                    $sum += $rate * ($second - $at);
                    $at = $second;
                }
                $rate = $next;
            }
            return $sum + $rate * max(0, $to - $at);
        };
        $kg = [];
        foreach (self::byDevice($readings, $changes) as $deviceId => $events) {
            $kg[$deviceId] = self::deviceWattSeconds($events, $initialStates[$deviceId] ?? 'ON', $dayEnd, $weighted) / 3_600_000;
        }
        return $kg;
    }

    public static function stateFactor(string $state, ?string $category = null, ?float $setpointC = null): float
    {
        $base = self::STATE_FACTOR[$state] ?? 0.0;
        if ($base === 0.0) {
            return 0.0;
        }
        if ($category === 'HVAC' && $setpointC !== null && $setpointC > self::HVAC_BASE_SETPOINT_C) {
            $delta = $setpointC - self::HVAC_BASE_SETPOINT_C;
            return max(0.0, 1.0 - ($delta * self::HVAC_REDUCTION_PER_C));
        }
        return $base;
    }

    /**
     * @param list<array{device_id: int, second: int, watts: float}> $readings
     * @param list<array{device_id: int, second: int, state: string, category?: string, setpoint_c?: ?float}> $changes
     * @return array<int, list<array{second: int, order: int, watts?: float, state?: string, category?: ?string, setpoint_c?: ?float}>>
     */
    private static function byDevice(array $readings, array $changes): array
    {
        $events = [];
        $order = 0;
        foreach ($readings as $r) {
            $events[$r['device_id']][] = ['second' => $r['second'], 'order' => $order++, 'watts' => (float) $r['watts']];
        }
        foreach ($changes as $c) {
            $events[$c['device_id']][] = [
                'second' => $c['second'],
                'order' => $order++,
                'state' => $c['state'],
                'category' => $c['category'] ?? null,
                'setpoint_c' => isset($c['setpoint_c']) ? (float) $c['setpoint_c'] : null,
            ];
        }
        foreach ($events as &$list) {
            usort($list, static fn (array $a, array $b): int => [$a['second'], $a['order']] <=> [$b['second'], $b['order']]);
        }
        unset($list);
        return $events;
    }

    /**
     * @param list<array{second: int, order: int, watts?: float, state?: string, category?: ?string, setpoint_c?: ?float}> $events
     * @param callable(int, int): float $span how much the seconds from the first to the second count
     */
    private static function deviceWattSeconds(array $events, string $state, int $dayEnd, callable $span): float
    {
        $watts = 0.0;
        $category = null;
        $setpointC = null;
        $from = 0;
        $sum = 0.0;
        foreach ($events as $event) {
            $at = max(0, min($event['second'], $dayEnd));
            if ($at > $from) {
                $sum += $watts * self::stateFactor($state, $category, $setpointC) * $span($from, $at);
            }
            $from = $at;
            if (isset($event['watts'])) {
                $watts = $event['watts'];
            } else {
                $state = (string) $event['state'];
                $category = $event['category'] ?? $category;
                $setpointC = array_key_exists('setpoint_c', $event) ? $event['setpoint_c'] : $setpointC;
            }
        }
        return $sum + ($dayEnd > $from ? $watts * self::stateFactor($state, $category, $setpointC) * $span($from, $dayEnd) : 0.0);
    }
}
