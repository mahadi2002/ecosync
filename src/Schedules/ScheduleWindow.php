<?php
declare(strict_types=1);

namespace App\Schedules;

use Closure;

/**
 * What a schedule wants a device to be at a moment (SCRUM-121). No database access.
 *
 * A schedule has the days it starts on, an on time and an off time. Each is HH:MM or DUSK or DAWN.
 * An off time at or before the on time ends the next day, so DUSK to DAWN runs through the night
 * and belongs to the day it started on.
 *
 * At a moment the schedule wants:
 *  - ON inside a window: from the on time of a chosen day to its off time;
 *  - OFF outside the windows on a day it has a say: a chosen day, or the morning after a chosen
 *    day's overnight window;
 *  - nothing (null) on other days, so the device is free there.
 * Wanting a state is a level, not an edge: a device switched by hand gets the scheduled state
 * back once the manual change's override has run out, and a jump of the simulated clock past an
 * on time still ends with the device on.
 */
final class ScheduleWindow
{
    public const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
    public const SUN_EVENTS = ['DUSK', 'DAWN'];

    /** @param Closure(string, string): int $sunMinute (DUSK or DAWN, Y-m-d) => minutes after midnight */
    public function __construct(private readonly Closure $sunMinute)
    {
    }

    public static function withSun(SunTimes $sun): self
    {
        return new self(static fn (string $event, string $date): int => $sun->minuteOf($event, $date));
    }

    /** True for HH:MM (00:00 to 23:59), DUSK and DAWN. */
    public static function isValidTime(string $value): bool
    {
        return in_array($value, self::SUN_EVENTS, true)
            || preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value) === 1;
    }

    /**
     * @param list<string> $days chosen days, from DAYS
     * @param string $at Y-m-d H:i:s
     * @return 'ON'|'OFF'|null
     */
    public function wanted(array $days, string $onAt, string $offAt, string $at): ?string
    {
        $time = strtotime($at);
        if ($time === false) {
            return null;
        }
        $today = date('Y-m-d', $time);
        $yesterday = date('Y-m-d', strtotime("$today -1 day"));
        $minute = (int) date('G', $time) * 60 + (int) date('i', $time);

        $todayChosen = in_array(self::dayOf($today), $days, true);
        $yesterdayChosen = in_array(self::dayOf($yesterday), $days, true);

        if ($todayChosen) {
            $on = $this->minute($onAt, $today);
            $off = $this->minute($offAt, $today);
            if ($off > $on ? ($minute >= $on && $minute < $off) : $minute >= $on) {
                return 'ON';
            }
        }
        $yesterdayOvernight = false;
        if ($yesterdayChosen) {
            $on = $this->minute($onAt, $yesterday);
            $off = $this->minute($offAt, $yesterday);
            if ($off <= $on) {
                $yesterdayOvernight = true;
                // The window that started yesterday ends at today's off time.
                if ($minute < $this->minute($offAt, $today)) {
                    return 'ON';
                }
            }
        }
        return $todayChosen || $yesterdayOvernight ? 'OFF' : null;
    }

    /** MON to SUN for a Y-m-d date. */
    public static function dayOf(string $date): string
    {
        return self::DAYS[(int) date('N', (int) strtotime($date)) - 1];
    }

    private function minute(string $value, string $date): int
    {
        if (in_array($value, self::SUN_EVENTS, true)) {
            return ($this->sunMinute)($value, $date);
        }
        return (int) substr($value, 0, 2) * 60 + (int) substr($value, 3, 2);
    }
}
