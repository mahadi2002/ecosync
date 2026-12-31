<?php
declare(strict_types=1);

namespace App\Simulation;

/**
 * The stricter comparison for the savings report: a day on which people themselves switch the lights, ACs and projector
 * of a room off when its last use of the day ends. Against that day the rules save only what is left: the gaps between
 * uses. Pure arithmetic on the scenario's occupancy rows and the changes of a replay; EnergyIntegrator does the rest.
 */
final class CarefulPeople
{
    /**
     * When people switch each device off for the day.
     *
     * @param list<ScenarioRow> $rows in time order
     * @param list<array{id: int, name: string, category: string, safety_critical: bool, room: string}> $devices
     * @return array<int, int> device id => second of the day; a room nobody uses, or that is in use until midnight, has none
     */
    public static function offAt(array $rows, array $devices): array
    {
        $last = [];
        $used = [];
        foreach ($rows as $row) {
            if ($row->type === ScenarioRow::OCCUPANCY) {
                if ($row->value === 1.0) {
                    $used[$row->target] = true;
                    unset($last[$row->target]);
                } elseif (isset($used[$row->target])) {
                    $last[$row->target] ??= $row->minute * 60;
                }
            }
        }
        $offAt = [];
        foreach ($devices as $d) {
            $peopleSwitchIt = in_array($d['category'], ['LIGHTING', 'HVAC'], true) || stripos($d['name'], 'projector') !== false;
            if ($peopleSwitchIt && !$d['safety_critical'] && isset($last[$d['room']])) {
                $offAt[$d['id']] = $last[$d['room']];
            }
        }
        return $offAt;
    }

    /**
     * The changes of a replay on such a day: after people switched a device off, nothing else happens to it.
     *
     * @param list<array{device_id: int, second: int, state: string, ...}> $changes empty for the day without rules
     * @param array<int, int> $offAt
     * @return list<array{device_id: int, second: int, state: string, ...}>
     */
    public static function apply(array $changes, array $offAt): array
    {
        $out = array_values(array_filter($changes, static fn (array $c): bool => !isset($offAt[$c['device_id']]) || $c['second'] < $offAt[$c['device_id']]));
        foreach ($offAt as $id => $second) {
            $out[] = ['device_id' => $id, 'second' => $second, 'state' => 'OFF'];
        }
        return $out;
    }
}
