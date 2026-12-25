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
 * At a moment the schedule wants ON inside a window, from the on time of a chosen day to its off
 * time, and nothing (null) outside the windows, where the device is free for the rules and people.
 * Inside a window it is a level, not an edge: a device switched off by hand is switched on again
 * once the manual change's override has run out, and a jump of the simulated clock past an on time
 * still ends with the device on. Switching off at the end of a window is an edge, done once by
 * ScheduleRunner (see lastEnded()), so a light switched on outside its window is not switched off.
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
     * Every time of a schedule row, each with its days: the first one, then the further ones.
     *
     * @param array{days: list<string>, on_at: string, off_at: string, more_times: list<array{string, string, list<string>}>, ...} $s
     * @return list<array{string, string, list<string>}>
     */
    public static function periods(array $s): array
    {
        return [[$s['on_at'], $s['off_at'], $s['days']], ...$s['more_times']];
    }

    /**
     * ON inside any of the periods. Where two of them overlap or touch, the device simply stays on.
     *
     * @param list<array{string, string, list<string>}> $periods
     */
    public function isOn(array $periods, string $at): bool
    {
        foreach ($periods as [$onAt, $offAt, $days]) {
            if ($this->wanted($days, $onAt, $offAt, $at) === 'ON') {
                return true;
            }
        }
        return false;
    }

    /**
     * The end of the latest window of any period that ended at or before $at, or null.
     *
     * @param list<array{string, string, list<string>}> $periods
     */
    public function lastEnd(array $periods, string $at): ?string
    {
        $ends = [];
        foreach ($periods as [$onAt, $offAt, $days]) {
            $ends[] = $this->lastEnded($days, $onAt, $offAt, $at)['end'] ?? '';
        }
        $last = max($ends ?: ['']);
        return $last === '' ? null : $last;
    }

    /**
     * The window $at is inside, or else the next one of any period.
     *
     * @param list<array{string, string, list<string>}> $periods
     * @return array{start: string, end: string}|null
     */
    public function nowOrNext(array $periods, string $at): ?array
    {
        $best = null;
        foreach ($periods as [$onAt, $offAt, $days]) {
            $w = $this->currentOrNext($days, $onAt, $offAt, $at);
            if ($w !== null && ($best === null || $w['start'] < $best['start'])) {
                $best = $w;
            }
        }
        return $best;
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
        foreach ([date('Y-m-d', strtotime("$today -1 day")), $today] as $start) {
            $w = $this->window($days, $onAt, $offAt, $start);
            if ($w !== null && $at >= $w['start'] && $at < $w['end']) {
                return 'ON';
            }
        }
        return null;
    }

    /**
     * The latest window that ended at or before $at, or null when none ended in the last two days.
     *
     * @param list<string> $days
     * @return array{start: string, end: string}|null Y-m-d H:i:s
     */
    public function lastEnded(array $days, string $onAt, string $offAt, string $at): ?array
    {
        $time = strtotime($at);
        if ($time === false) {
            return null;
        }
        $today = date('Y-m-d', $time);
        $best = null;
        foreach ([-2, -1, 0] as $offset) {
            $w = $this->window($days, $onAt, $offAt, date('Y-m-d', strtotime("$today $offset day")));
            if ($w !== null && $w['end'] <= $at && ($best === null || $w['end'] > $best['end'])) {
                $best = $w;
            }
        }
        return $best;
    }

    /**
     * The window $at is inside, or else the next one to start within a week.
     *
     * @param list<string> $days
     * @return array{start: string, end: string}|null Y-m-d H:i:s
     */
    public function currentOrNext(array $days, string $onAt, string $offAt, string $at): ?array
    {
        $today = substr($at, 0, 10);
        for ($offset = -1; $offset <= 7; $offset++) {
            $w = $this->window($days, $onAt, $offAt, date('Y-m-d', (int) strtotime("$today $offset day")));
            if ($w !== null && $w['end'] > $at) {
                return $w;
            }
        }
        return null;
    }

    /**
     * The window that starts on $date, or null when $date is not a chosen day. An off time at or
     * before the on time ends the next day.
     *
     * @param list<string> $days
     * @return array{start: string, end: string}|null Y-m-d H:i:s
     */
    private function window(array $days, string $onAt, string $offAt, string $date): ?array
    {
        if (!in_array(self::dayOf($date), $days, true)) {
            return null;
        }
        $on = $this->minute($onAt, $date);
        $off = $this->minute($offAt, $date);
        $endDate = $off > $on ? $date : date('Y-m-d', (int) strtotime("$date +1 day"));
        if ($off <= $on) {
            $off = $this->minute($offAt, $endDate);
        }
        $clock = static fn (string $d, int $m): string => sprintf('%s %02d:%02d:00', $d, intdiv($m, 60), $m % 60);
        return ['start' => $clock($date, $on), 'end' => $clock($endDate, $off)];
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
