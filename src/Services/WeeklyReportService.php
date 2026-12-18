<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\ValidationException;
use App\Repositories\SettingsRepository;
use App\Repositories\SimulationRepository;
use App\Repositories\WeeklyReportRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * One-page weekly energy report (SCRUM-92). The week is an ISO week string "YYYY-Www" and runs
 * Monday 00:00 to Sunday 23:59:59 of simulated time. Without a week, the week of the simulated day.
 */
final class WeeklyReportService
{
    public const ALERT_TYPES = ['OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN'];
    private const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    public function __construct(
        private readonly WeeklyReportRepository $reports,
        private readonly SettingsRepository $settings,
        private readonly SimulationRepository $simulation,
    ) {
    }

    public static function create(): self
    {
        $pdo = Database::connection();
        return new self(new WeeklyReportRepository($pdo), new SettingsRepository($pdo), new SimulationRepository($pdo));
    }

    /**
     * @return array{week: string, start: DateTimeImmutable, end: DateTimeImmutable}
     * @throws ValidationException 400 for anything but a real ISO week from 2020 to 2100
     */
    public static function parseWeek(string $week): array
    {
        // \z, not $: "$" would let a trailing newline through.
        if (!preg_match('/^(20(?:2\d|[3-9]\d)|2100)-W(0[1-9]|[1-4]\d|5[0-3])\z/', $week, $m)) {
            throw new ValidationException('Week must look like 2026-W52 (ISO week, 01 to 53, years 2020 to 2100).');
        }
        $zone = new DateTimeZone('Asia/Dhaka');
        $start = (new DateTimeImmutable('now', $zone))->setISODate((int) $m[1], (int) $m[2], 1)->setTime(0, 0, 0);
        // Week 53 of a year with 52 weeks rolls into week 01 of the next year: refuse it.
        if ($start->format('o-\WW') !== $week) {
            throw new ValidationException("Year {$m[1]} has no week {$m[2]}.");
        }
        return ['week' => $week, 'start' => $start, 'end' => $start->modify('+6 days')->setTime(23, 59, 59)];
    }

    /** The ISO week of a simulated time ("Y-m-d H:i:s"); today (Asia/Dhaka) when there is none or it is not a date. */
    public static function weekOf(?string $simTime, DateTimeImmutable $today): string
    {
        $zone = new DateTimeZone('Asia/Dhaka');
        $day = $simTime !== null && $simTime !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $simTime, $zone)
            : false;
        return ($day ?: $today->setTimezone($zone))->format('o-\WW');
    }

    /**
     * @return array<string, mixed>
     * @throws ValidationException 400 for a bad week
     */
    public function report(?string $week): array
    {
        $week ??= self::weekOf($this->simulation->scenarioAndTime()['sim_time'] ?? null, new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')));
        $range = self::parseWeek($week);
        $from = $range['start']->format('Y-m-d H:i:s');
        $to = $range['end']->format('Y-m-d H:i:s');
        [$factor, $tariff] = $this->factors();

        $perDay = $this->reports->kwhByDay($from, $to);
        $days = [];
        $total = 0.0;
        $busiest = null;
        foreach (self::WEEKDAYS as $i => $name) {
            $date = $range['start']->modify("+$i days")->format('Y-m-d');
            $kwh = $perDay[$date] ?? 0.0;
            $total += $kwh;
            $days[] = ['date' => $date, 'weekday' => $name, 'kwh' => round($kwh, 3)];
            if ($kwh > 0 && ($busiest === null || $kwh > $busiest['kwh'])) {
                $busiest = ['date' => $date, 'weekday' => $name, 'kwh' => round($kwh, 3)];
            }
        }

        $run = $this->reports->latestSavingsRun();
        $counts = $this->reports->alertCountsByType($from, $to);
        $byType = [];
        foreach (self::ALERT_TYPES as $type) {
            $byType[$type] = $counts[$type] ?? 0;
        }

        return [
            'week' => $week,
            'start' => $range['start']->format('Y-m-d'),
            'end' => $range['end']->format('Y-m-d'),
            'has_data' => $total > 0,
            'carbon_factor_kg_per_kwh' => $factor,
            'tariff_bdt_per_kwh' => $tariff,
            'totals' => [
                'kwh' => round($total, 3),
                'co2_kg' => round($total * $factor, 3),
                'bdt' => round($total * $tariff, 2),
            ],
            'days' => $days,
            'busiest_day' => $busiest,
            'savings' => [ // the latest comparison overall: runs are stamped with the real clock, the week is simulated
                'latest' => $run === null ? null : SavingsCalculator::runRow($run),
            ],
            'alerts' => ['total' => array_sum($byType), 'by_type' => $byType],
        ];
    }

    /** @return array{0: float, 1: float} carbon factor (kg/kWh) and tariff (BDT/kWh), the savings report's defaults when unset */
    private function factors(): array
    {
        $all = $this->settings->all();
        $number = static fn (string $key, float $default): float =>
            isset($all[$key]) && is_numeric($all[$key]) && (float) $all[$key] >= 0 ? (float) $all[$key] : $default;
        return [
            $number('carbon_factor_kg_per_kwh', SavingsCalculator::DEFAULT_CARBON_FACTOR),
            $number('tariff_bdt_per_kwh', SavingsCalculator::DEFAULT_TARIFF),
        ];
    }
}
