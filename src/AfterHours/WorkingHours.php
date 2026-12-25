<?php
declare(strict_types=1);

namespace App\AfterHours;

/**
 * One site's working hours (SCRUM-122). No database access.
 *
 * Inside working hours: a chosen day, from start (inclusive) to end (exclusive). An end at or before
 * the start runs past midnight (a night shift) and belongs to the day it started on. Everything else,
 * including the whole of a day that is not chosen, is after hours. $more holds further hours, each with its
 * own days, for a place that closes in between or has other hours on Friday.
 */
final class WorkingHours
{
    public const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
    public const DEFAULT_START = '09:00';
    public const DEFAULT_END = '18:00';
    /** A home or flat is in use from early to late; nobody is asked about a light at 18:00. */
    public const HOME_START = '06:00';
    public const HOME_END = '23:00';
    public const DEFAULT_GRACE_MINUTES = 30;
    public const MAX_GRACE_MINUTES = 1440;

    /**
     * @param list<string> $days
     * @param list<array{string, string, list<string>}> $more
     */
    public function __construct(
        public readonly string $start,
        public readonly string $end,
        public readonly array $days,
        public readonly int $graceMinutes,
        public readonly array $more = [],
    ) {
    }

    /**
     * The defaults from the settings table (working_hours_start, working_hours_end, working_days,
     * after_hours_grace_minutes), falling back to 09:00 to 18:00 every day and 30 minutes. A start
     * equal to the end would never be after hours, so it falls back to 09:00 to 18:00 too.
     *
     * @param array<string, string> $settings
     */
    public static function fromSettings(array $settings): self
    {
        $start = $settings['working_hours_start'] ?? '';
        $end = $settings['working_hours_end'] ?? '';
        $start = self::isTime($start) ? $start : self::DEFAULT_START;
        $end = self::isTime($end) ? $end : self::DEFAULT_END;
        if ($start === $end) {
            [$start, $end] = [self::DEFAULT_START, self::DEFAULT_END];
        }
        $days = self::parseDays($settings['working_days'] ?? '');
        $grace = $settings['after_hours_grace_minutes'] ?? '';
        return new self(
            $start,
            $end,
            $days === [] ? self::DAYS : $days,
            ctype_digit($grace) ? min((int) $grace, self::MAX_GRACE_MINUTES) : self::DEFAULT_GRACE_MINUTES,
        );
    }

    /** The hours of a home, every day, with the same wait. */
    public function forHome(): self
    {
        return new self(self::HOME_START, self::HOME_END, self::DAYS, $this->graceMinutes);
    }

    public static function isTime(string $value): bool
    {
        return preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value) === 1;
    }

    /** @return list<string> the known days in $csv, in week order */
    public static function parseDays(string $csv): array
    {
        $chosen = array_map('trim', explode(',', strtoupper($csv)));
        return array_values(array_filter(self::DAYS, static fn (string $d): bool => in_array($d, $chosen, true)));
    }

    /** @param string $at Y-m-d H:i:s */
    public function isAfterHours(string $at): bool
    {
        $time = strtotime($at);
        if ($time === false) {
            return false;
        }
        $hhmm = date('H:i', $time);
        $today = self::dayOf($time);
        $yesterday = self::dayOf((int) strtotime('-1 day', $time));
        foreach ([[$this->start, $this->end, $this->days], ...$this->more] as [$start, $end, $days]) {
            // Past midnight: today's from the start, or yesterday's until the end.
            $inToday = in_array($today, $days, true) && $hhmm >= $start && ($hhmm < $end || $end <= $start);
            $inYesterday = $end <= $start && in_array($yesterday, $days, true) && $hhmm < $end;
            if ($inToday || $inYesterday) {
                return false;
            }
        }
        return true;
    }

    /**
     * When working hours next begin after $at (Y-m-d H:i:s), for "keep on until tomorrow". Within a
     * week there is always one, since at least one day is chosen.
     */
    public function nextStart(string $at): string
    {
        $time = (int) strtotime($at);
        $starts = [[$this->start, $this->days], ...array_map(static fn (array $p): array => [$p[0], $p[2]], $this->more)];
        sort($starts); // by time
        for ($i = 0; $i <= 7; $i++) {
            $day = (int) strtotime("+$i day", $time);
            foreach ($starts as [$start, $days]) {
                $candidate = date('Y-m-d', $day) . ' ' . $start . ':00';
                if (in_array(self::dayOf($day), $days, true) && $candidate > $at) {
                    return $candidate;
                }
            }
        }
        return date('Y-m-d H:i:s', (int) strtotime('+1 day', $time));
    }

    private static function dayOf(int $time): string
    {
        return self::DAYS[(int) date('N', $time) - 1];
    }
}
