<?php
declare(strict_types=1);

namespace App\Schedules;

use App\Exceptions\ValidationException;

/**
 * The times after the first one, for a device's schedule and a place's working hours. Each has its own days, so a lamp
 * can be on 15:00 to 17:00 and 18:00 to 21:00 from Sunday to Thursday, and 10:00 to 12:00 on Friday.
 * In the code: a list of [from, to, days]. In the more_times column: "18:00-21:00 SUN+MON,10:00-12:00 FRI".
 *
 * @phpstan-type Period array{string, string, list<string>}
 */
final class TimePeriods
{
    /** With the first one, five times. */
    public const MAX_MORE = 4;

    /** @return list<Period> */
    public static function parse(string $stored): array
    {
        $out = [];
        foreach (explode(',', $stored) as $period) {
            if (preg_match('/^([^- ]+)-([^- ]+) ([A-Z+]+)$/', $period, $m) === 1) {
                $out[] = [$m[1], $m[2], explode('+', $m[3])];
            }
        }
        return $out;
    }

    /** @param list<Period> $periods */
    public static function store(array $periods): string
    {
        return implode(',', array_map(static fn (array $p): string => "$p[0]-$p[1] " . implode('+', $p[2]), $periods));
    }

    /**
     * The list as the API gives it.
     *
     * @param list<Period> $periods
     * @return list<array<string, string|list<string>>>
     */
    public static function output(array $periods, string $from, string $to): array
    {
        return array_map(static fn (array $p): array => ['days' => $p[2], $from => $p[0], $to => $p[1]], $periods);
    }

    /**
     * Checks the "more" list of a request: [{"days": ["FRI"], <$from>: "18:00", <$to>: "21:00"}, ...]. Left out means
     * none; a time without days has the days of the first one.
     *
     * @param list<string> $firstDays
     * @param callable(string): bool $isTime
     * @return list<Period>
     */
    public static function fromInput(mixed $more, array $firstDays, string $from, string $to, callable $isTime, string $wrongTime): array
    {
        if ($more === null) {
            return [];
        }
        if (!is_array($more) || !array_is_list($more)) {
            throw new ValidationException('more must be a list of times.');
        }
        if (count($more) > self::MAX_MORE) {
            throw new ValidationException('Choose up to ' . (self::MAX_MORE + 1) . ' times.');
        }
        $out = [];
        foreach ($more as $i => $period) {
            $nr = $i + 2;
            $period = is_array($period) ? $period : [];
            $days = $period['days'] ?? $firstDays;
            if (!is_array($days) || $days === []) {
                throw new ValidationException("Time $nr: choose at least one day.");
            }
            $known = array_values(array_filter(ScheduleWindow::DAYS, static fn (string $d): bool => in_array($d, $days, true)));
            if (count($known) !== count($days)) {
                throw new ValidationException("Time $nr: days must be MON, TUE, WED, THU, FRI, SAT or SUN.");
            }
            [$start, $end] = array_map(static fn (mixed $v): string => is_string($v) ? strtoupper(trim($v)) : '', [$period[$from] ?? null, $period[$to] ?? null]);
            if (!$isTime($start) || !$isTime($end)) {
                throw new ValidationException("Time $nr: $wrongTime");
            }
            if ($start === $end) {
                throw new ValidationException("Time $nr: the start and the end must be different.");
            }
            $out[] = [$start, $end, $known];
        }
        return $out;
    }
}
