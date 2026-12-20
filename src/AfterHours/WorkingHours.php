<?php
declare(strict_types=1);

namespace App\AfterHours;

/**
 * One site's working hours (SCRUM-122). No database access.
 *
 * Inside working hours: a chosen day, from start (inclusive) to end (exclusive). An end at or before
 * the start runs past midnight (a night shift) and belongs to the day it started on. Everything else,
 * including the whole of a day that is not chosen, is after hours.
 */
final class WorkingHours
{
    public const DAYS = ['MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT', 'SUN'];
    public const DEFAULT_START = '09:00';
    public const DEFAULT_END = '18:00';
    public const DEFAULT_GRACE_MINUTES = 30;
    public const MAX_GRACE_MINUTES = 1440;

    /** @param list<string> $days */
    public function __construct(
        public readonly string $start,
        public readonly string $end,
        public readonly array $days,
        public readonly int $graceMinutes,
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
        if ($this->end > $this->start) {
            return !(in_array($today, $this->days, true) && $hhmm >= $this->start && $hhmm < $this->end);
        }
        // A shift past midnight: today's from the start, or yesterday's until the end.
        $inToday = in_array($today, $this->days, true) && $hhmm >= $this->start;
        $inYesterday = in_array($yesterday, $this->days, true) && $hhmm < $this->end;
        return !($inToday || $inYesterday);
    }

    /**
     * When working hours next begin after $at (Y-m-d H:i:s), for "keep on until tomorrow". Within a
     * week there is always one, since at least one day is chosen.
     */
    public function nextStart(string $at): string
    {
        $time = (int) strtotime($at);
        for ($i = 0; $i <= 7; $i++) {
            $day = (int) strtotime("+$i day", $time);
            $candidate = date('Y-m-d', $day) . ' ' . $this->start . ':00';
            if (in_array(self::dayOf($day), $this->days, true) && $candidate > $at) {
                return $candidate;
            }
        }
        return date('Y-m-d H:i:s', (int) strtotime('+1 day', $time));
    }

    private static function dayOf(int $time): string
    {
        return self::DAYS[(int) date('N', $time) - 1];
    }
}
