<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Devices\EnergyBasis;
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

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null): self
    {
        $pdo = Database::connection();
        return new self(new WeeklyReportRepository($pdo, $scope), new SettingsRepository($pdo), new SimulationRepository($pdo));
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
        $period = $this->period($range['start'], $range['end']);

        $days = [];
        $busiest = null;
        foreach ($period['days'] as $i => $day) {
            $days[] = ['date' => $day['date'], 'weekday' => self::WEEKDAYS[$i], 'kwh' => $day['kwh']];
            if ($day['kwh'] > 0 && ($busiest === null || $day['kwh'] > $busiest['kwh'])) {
                $busiest = ['date' => $day['date'], 'weekday' => self::WEEKDAYS[$i], 'kwh' => $day['kwh']];
            }
        }

        return [
            'week' => $week,
            'start' => $period['start'],
            'end' => $period['end'],
            'has_data' => $period['has_data'],
            'carbon_factor_kg_per_kwh' => $period['carbon_factor_kg_per_kwh'],
            'tariff_bdt_per_kwh' => $period['tariff_bdt_per_kwh'],
            'totals' => $period['totals'],
            'days' => $days,
            'busiest_day' => $busiest,
            'savings' => $period['savings'],
            'alerts' => $period['alerts'],
            // SCRUM-111: added fields only
            'energy_basis' => $period['energy_basis'],
            'by_device' => $period['by_device'],
        ];
    }

    /**
     * The figures every report shares, for the days from $start to $end (simulated time): totals,
     * kWh per day (every day, 0 when there are no readings), the latest savings run, alerts by type,
     * and kWh per device marked measured or estimated (SCRUM-111). The weekly and monthly reports
     * are both built on this, so their numbers always agree.
     *
     * @return array{start: string, end: string, has_data: bool, carbon_factor_kg_per_kwh: float, tariff_bdt_per_kwh: float,
     *     totals: array{kwh: float, co2_kg: float, bdt: float}, days: list<array{date: string, kwh: float}>,
     *     savings: array{latest: array<string, mixed>|null}, alerts: array{total: int, by_type: array<string, int>},
     *     energy_basis: array{measured_kwh: float, estimated_kwh: float}, by_device: list<array<string, mixed>>}
     */
    public function period(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $from = $start->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $to = $end->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        [$factor, $tariff] = $this->factors();

        $perDay = $this->reports->kwhByDay($from, $to);
        $days = [];
        $total = 0.0;
        for ($day = $start->setTime(0, 0, 0); $day <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $kwh = $perDay[$date] ?? 0.0;
            $total += $kwh;
            $days[] = ['date' => $date, 'kwh' => round($kwh, 3)];
        }

        $run = $this->reports->latestSavingsRun();
        $counts = $this->reports->alertCountsByType($from, $to);
        $byType = [];
        foreach (self::ALERT_TYPES as $type) {
            $byType[$type] = $counts[$type] ?? 0;
        }

        $byDevice = [];
        $basis = [EnergyBasis::MEASURED => 0.0, EnergyBasis::ESTIMATED => 0.0];
        foreach ($this->reports->kwhByDevice($from, $to) as $row) {
            $kind = EnergyBasis::forPeriod($row['sensor_seen_at'], $from, $to);
            $basis[$kind] += $row['kwh'];
            $byDevice[] = [
                'device_id' => $row['device_id'],
                'name' => $row['name'],
                'category' => $row['category'],
                'rated_watt' => $row['rated_watt'],
                'watt_source' => $row['watt_source'],
                'kwh' => round($row['kwh'], 3),
                'energy_basis' => $kind,
            ];
        }

        return [
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'has_data' => $total > 0,
            'carbon_factor_kg_per_kwh' => $factor,
            'tariff_bdt_per_kwh' => $tariff,
            'totals' => [
                'kwh' => round($total, 3),
                'co2_kg' => round($total * $factor, 3),
                'bdt' => round($total * $tariff, 2),
            ],
            'days' => $days,
            'savings' => [ // the latest comparison overall: runs are stamped with the real clock, the period is simulated
                'latest' => $run === null ? null : SavingsCalculator::runRow($run),
            ],
            'alerts' => ['total' => array_sum($byType), 'by_type' => $byType],
            'energy_basis' => [
                'measured_kwh' => round($basis[EnergyBasis::MEASURED], 3),
                'estimated_kwh' => round($basis[EnergyBasis::ESTIMATED], 3),
            ],
            'by_device' => $byDevice,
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
