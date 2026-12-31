<?php
declare(strict_types=1);

namespace App\Energy;

/**
 * What a place did not use because EcoSync switched a device off: an estimate, since nobody knows how long it would have
 * stayed on. It is kept low on purpose:
 *  - only when a person had switched the device on; what EcoSync switches on and off again itself saves nothing;
 *  - from the switch-off until the device is on again, and for CAP_MINUTES at most.
 */
final class AvoidedUse
{
    public const CAP_MINUTES = 60;

    /**
     * @param list<array{device_id: int, at: string, on: bool, by: string}> $changes the switches, by device and time; by is
     *        PERSON, or what in EcoSync did it. The last one before $from is among them, so it is known who switched on.
     * @return list<array{device_id: int, by: string, hours: array<int, float>}> hours: hour of the day => hours not used in it
     */
    public static function of(array $changes, string $from, string $until): array
    {
        [$start, $end] = [strtotime($from), strtotime($until)];
        $found = [];
        $before = null;
        foreach ($changes as $i => $change) {
            $same = $before !== null && $before['device_id'] === $change['device_id'];
            $onByPerson = !$same || ($before['on'] && $before['by'] === 'PERSON'); // no earlier row: it was on from the start
            $before = $change;
            $at = strtotime($change['at']);
            if ($change['on'] || $change['by'] === 'PERSON' || !$onByPerson || $at < $start || $at >= $end) {
                continue;
            }
            $next = $changes[$i + 1] ?? null;
            $stop = min($end, $at + self::CAP_MINUTES * 60);
            if ($next !== null && $next['device_id'] === $change['device_id']) {
                $stop = min($stop, strtotime($next['at']));
            }
            $hours = [];
            for ($t = $at; $t < $stop; $t = $edge) {
                $edge = min($stop, $t - $t % 3600 + 3600); // Dhaka is a whole number of hours from UTC
                $hours[(int) date('G', $t)] = ($edge - $t) / 3600;
            }
            $found[] = ['device_id' => $change['device_id'], 'by' => $change['by'], 'hours' => $hours];
        }
        return $found;
    }
}
