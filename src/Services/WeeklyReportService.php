<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ClockRepository;
use App\AppMode;
use App\Database;
use App\Devices\EnergyBasis;
use App\Energy\FlowDays;
use App\Energy\Prices;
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
    /** Always listed, also with none; every other kind is listed when there was one. */
    public const ALERT_TYPES = ['OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN'];
    private const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    public function __construct(
        private readonly WeeklyReportRepository $reports,
        private readonly SettingsRepository $settings,
        private readonly SimulationRepository $simulation,
        private readonly Prices $prices,
        /** The Energy flow card's figures per day (CALC-2); without it there is no net bill. */
        private readonly ?FlowDays $flows = null,
        /** null reads APP_MODE; tests pass it */
        private readonly ?bool $live = null,
    ) {
    }

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null, ?FlowDays $flows = null): self
    {
        $pdo = Database::connection();
        return new self(new WeeklyReportRepository($pdo, $scope), new SettingsRepository($pdo), new SimulationRepository($pdo, (new ClockRepository($pdo))->forScope($scope ?? SpaceScope::everything())),
            Prices::create($pdo), $flows ?? FlowDays::create($pdo, $scope));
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
            $days[] = ['date' => $day['date'], 'weekday' => self::WEEKDAYS[$i], 'kwh' => $day['kwh'], 'net_bdt' => $day['net_bdt']];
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
            'price_note' => $period['price_note'],
            'totals' => $period['totals'],
            'net' => $period['net'],
            'days' => $days,
            'busiest_day' => $busiest,
            'savings' => $period['savings'],
            'alerts' => $period['alerts'],
            // SCRUM-111: added fields only
            'energy_basis' => $period['energy_basis'],
            'by_device' => $period['by_device'],
            'by_floor' => $period['by_floor'],
            'by_room' => $period['by_room'],
        ];
    }

    /**
     * The figures every report shares, for the days from $start to $end (simulated time): totals,
     * kWh per day (every day, 0 when there are no readings), the latest savings run, alerts by type,
     * and kWh per device marked measured or estimated (SCRUM-111). The weekly and monthly reports
     * are both built on this, so their numbers always agree.
     *
     * @return array{start: string, end: string, has_data: bool, carbon_factor_kg_per_kwh: float, price_note: string,
     *     totals: array{kwh: float, co2_kg: float, bdt: float}, net: array<string, mixed>|null,
     *     days: list<array{date: string, kwh: float, bdt: float, net_bdt: ?float}>,
     *     savings: array{latest: array<string, mixed>|null}, alerts: array{total: int, by_type: array<string, int>},
     *     energy_basis: array{measured_kwh: float, estimated_kwh: float}, by_device: list<array<string, mixed>>,
     *     by_floor: list<array<string, mixed>>, by_room: list<array<string, mixed>>}
     */
    public function period(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $from = $start->setTime(0, 0, 0)->format('Y-m-d H:i:s');
        $to = $end->setTime(23, 59, 59)->format('Y-m-d H:i:s');
        $factor = $this->carbonFactor();

        $perDay = $this->reports->kwhByDay($from, $to);
        [$cost, $sites] = $this->cost($from, $to);
        $net = $this->net($from, $to, $cost);
        $costOfDay = [];
        foreach ($cost as $byDay) {
            foreach ($byDay as $date => $bdt) {
                $costOfDay[$date] = ($costOfDay[$date] ?? 0.0) + $bdt;
            }
        }
        $days = [];
        $total = 0.0;
        for ($day = $start->setTime(0, 0, 0); $day <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $kwh = $perDay[$date] ?? 0.0;
            $total += $kwh;
            $days[] = ['date' => $date, 'kwh' => round($kwh, 3), 'bdt' => round($costOfDay[$date] ?? 0.0, 2), 'net_bdt' => $net['by_day'][$date] ?? null];
        }

        $run = $this->reports->latestSavingsRun();
        $counts = $this->reports->alertCountsByType($from, $to);
        $byType = [];
        foreach (self::ALERT_TYPES as $type) {
            $byType[$type] = $counts[$type] ?? 0;
        }
        $byType += $counts;

        $byDevice = [];
        $floors = [];
        $rooms = [];
        $basis = [EnergyBasis::MEASURED => 0.0, EnergyBasis::ESTIMATED => 0.0];
        foreach ($this->reports->kwhByDevice($from, $to) as $row) {
            // The energy of UIU's simulated day was never measured, also when the device has a real meter (J3-1).
            $kind = ($this->live ?? AppMode::isLive()) || $row['real_clock'] ? EnergyBasis::forPeriod($row['sensor_seen_at'], $from, $to) : EnergyBasis::ESTIMATED;
            $basis[$kind] += $row['kwh'];
            $where = ['place' => $row['place'], 'floor' => $row['floor']];
            self::addTo($floors, $row['place'] . "\n" . $row['floor'], $where, $row['kwh']);
            self::addTo($rooms, (string) $row['zone_id'], $where + ['room' => $row['room']], $row['kwh']);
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
            'price_note' => $this->prices->note($sites),
            'totals' => [
                'kwh' => round($total, 3),
                'co2_kg' => round($total * $factor, 3),
                'bdt' => round(array_sum($costOfDay), 2),
            ],
            'net' => $net === null ? null : array_diff_key($net, ['by_day' => true]),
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
            // For the printed report of a large building: its 1,300 devices would fill 20 pages.
            'by_floor' => self::biggestFirst($floors),
            'by_room' => self::biggestFirst($rooms),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $groups
     * @param array<string, string> $names
     */
    private static function addTo(array &$groups, string $key, array $names, float $kwh): void
    {
        $groups[$key] ??= $names + ['devices' => 0, 'kwh' => 0.0];
        $groups[$key]['devices']++;
        $groups[$key]['kwh'] += $kwh;
    }

    /**
     * @param array<string, array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private static function biggestFirst(array $groups): array
    {
        usort($groups, static fn (array $a, array $b): int => $b['kwh'] <=> $a['kwh']);
        return array_map(static fn (array $g): array => ['kwh' => round($g['kwh'], 3)] + $g, $groups);
    }

    /**
     * The net electricity bill (CALC-2): for a place with panels or a battery the Energy flow card's bill of
     * each day (grid bought at the normal and the peak price, minus solar sold), for any other place the cost of
     * all its energy, the same as the totals. A solar place's day with energy but no flow data has no net bill:
     * it counts at the cost of its energy and its date is in days_missing.
     *
     * @param array<int, array<string, float>> $cost site id => "Y-m-d" => BDT for all energy used
     * @return array{bdt: ?float, solar: bool, import_kwh: float, import_bdt: float, export_kwh: float, export_bdt: float,
     *     days_recorded: int, days_missing: list<string>, export_rate: float,
     *     by_day: array<string, ?float>}|null null without flow figures; bdt null when no solar day of the period has any
     */
    private function net(string $from, string $to, array $cost): ?array
    {
        if ($this->flows === null) {
            return null;
        }
        $recorded = $this->flows->days($from, $to);
        $withSolar = $this->flows->withSolar();
        $flowBdt = [];
        $plainBdt = [];
        $recordedDays = [];
        $missing = [];
        $sum = ['import_kwh' => 0.0, 'import_bdt' => 0.0, 'export_kwh' => 0.0, 'export_bdt' => 0.0];
        $solar = false;
        foreach (array_keys($cost + $recorded) as $site) {
            $flows = $recorded[$site] ?? [];
            // A place that had panels then, even if they are gone from its settings now, keeps its flow figures.
            $hasSolar = ($withSolar[$site] ?? false)
                || array_filter($flows, static fn (array $f): bool => $f['totals']['solar_kwh'] > 0 || $f['totals']['battery_in_kwh'] > 0) !== [];
            $solar = $solar || $hasSolar;
            foreach (array_keys(($cost[$site] ?? []) + $flows) as $day) {
                if ($hasSolar && isset($flows[$day])) {
                    $flowBdt[$day] = ($flowBdt[$day] ?? 0.0) + $flows[$day]['money']['net_bdt'];
                    $recordedDays[$day] = true;
                    foreach (['import_kwh', 'export_kwh'] as $key) {
                        $sum[$key] += $flows[$day]['totals'][$key];
                    }
                    foreach (['import_bdt', 'export_bdt'] as $key) {
                        $sum[$key] += $flows[$day]['money'][$key];
                    }
                    continue;
                }
                $used = $cost[$site][$day] ?? 0.0;
                $plainBdt[$day] = ($plainBdt[$day] ?? 0.0) + $used;
                if ($hasSolar && $used > 0) {
                    $missing[$day] = $day;
                }
            }
        }
        ksort($missing);
        $byDay = [];
        foreach (array_keys($flowBdt + $plainBdt) as $day) {
            $byDay[$day] = isset($missing[$day]) ? null : round(($flowBdt[$day] ?? 0.0) + ($plainBdt[$day] ?? 0.0), 2);
        }
        return [
            'bdt' => $missing !== [] && $recordedDays === [] ? null : round(array_sum($flowBdt) + array_sum($plainBdt), 2),
            'solar' => $solar,
            'import_kwh' => round($sum['import_kwh'], 3),
            'import_bdt' => round($sum['import_bdt'], 2),
            'export_kwh' => round($sum['export_kwh'], 3),
            'export_bdt' => round($sum['export_bdt'], 2),
            'days_recorded' => count($recordedDays),
            'days_missing' => array_values($missing),
            'export_rate' => $this->prices->exportRate(),
            'by_day' => $byDay,
        ];
    }

    /**
     * What all energy used costs before solar: each place's kWh at its own price in the hour it was used.
     *
     * @return array{0: array<int, array<string, float>>, 1: list<int>} site id => "Y-m-d" => BDT, and the sites with energy
     */
    private function cost(string $from, string $to): array
    {
        $cost = [];
        foreach ($this->reports->kwhBySiteDayAndHour($from, $to) as $site => $days) {
            foreach ($days as $day => $hours) {
                $cost[$site][$day] = $this->prices->costOfHours($site, $hours);
            }
        }
        return [$cost, array_keys($cost)];
    }

    /** kg CO2 per kWh, the savings report's default when unset. */
    private function carbonFactor(): float
    {
        $value = $this->settings->all()['carbon_factor_kg_per_kwh'] ?? null;
        return is_numeric($value) && (float) $value >= 0 ? (float) $value : SavingsCalculator::DEFAULT_CARBON_FACTOR;
    }
}
