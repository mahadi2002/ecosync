<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ClockRepository;
use App\Database;
use App\Energy\FlowDays;
use App\Exceptions\ValidationException;
use App\Repositories\SimulationRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Monthly energy report (SCRUM-111). The month is "YYYY-MM" and runs from the 1st 00:00 to the last
 * day 23:59:59 of simulated time; without a month, the month of the simulated day. The figures come
 * from WeeklyReportService::period(), the same code as the weekly report, so a week inside the month
 * shows the same kWh in both. Each week row covers only the days of that week that fall in the month.
 * SCRUM-124: "solar" holds the rooftop solar figures for the month (SolarReportService), at the same
 * prices and carbon factor; null when the service is built without it.
 */
final class MonthlyReportService
{
    private const WEEKDAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    public function __construct(
        private readonly WeeklyReportService $periods,
        private readonly SimulationRepository $simulation,
        private readonly ?SolarReportService $solar = null,
    ) {
    }

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null): self
    {
        $flows = FlowDays::create(Database::connection(), $scope); // one read of the flow data for the net bill and the solar part
        return new self(WeeklyReportService::create($scope, $flows), new SimulationRepository(Database::connection(), (new ClockRepository(Database::connection()))->forScope($scope ?? SpaceScope::everything())), SolarReportService::create($scope, $flows));
    }

    /**
     * @return array{month: string, start: DateTimeImmutable, end: DateTimeImmutable}
     * @throws ValidationException 400 for anything but a month from 2020-01 to 2100-12
     */
    public static function parseMonth(string $month): array
    {
        // \z, not $: "$" would let a trailing newline through.
        if (!preg_match('/^(20(?:2\d|[3-9]\d)|2100)-(0[1-9]|1[0-2])\z/', $month, $m)) {
            throw new ValidationException('Month must look like 2026-12 (years 2020 to 2100).');
        }
        $start = (new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->setDate((int) $m[1], (int) $m[2], 1)->setTime(0, 0, 0);
        return ['month' => $month, 'start' => $start, 'end' => $start->modify('last day of this month')->setTime(23, 59, 59)];
    }

    /** The month of a simulated time ("Y-m-d H:i:s"); this month (Asia/Dhaka) when there is none or it is not a date. */
    public static function monthOf(?string $simTime, DateTimeImmutable $today): string
    {
        $zone = new DateTimeZone('Asia/Dhaka');
        $day = $simTime !== null && $simTime !== ''
            ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $simTime, $zone)
            : false;
        return ($day ?: $today->setTimezone($zone))->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     * @throws ValidationException 400 for a bad month
     */
    public function report(?string $month): array
    {
        $month ??= self::monthOf($this->simulation->scenarioAndTime()['sim_time'] ?? null, new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')));
        $range = self::parseMonth($month);
        $period = $this->periods->period($range['start'], $range['end']);
        $factor = $period['carbon_factor_kg_per_kwh'];

        $days = [];
        $weeks = [];
        $busiest = null;
        foreach ($period['days'] as $day) {
            $date = new DateTimeImmutable($day['date']);
            $weekday = self::WEEKDAYS[(int) $date->format('N') - 1];
            $days[] = ['date' => $day['date'], 'weekday' => $weekday, 'kwh' => $day['kwh'], 'net_bdt' => $day['net_bdt']];
            if ($day['kwh'] > 0 && ($busiest === null || $day['kwh'] > $busiest['kwh'])) {
                $busiest = ['date' => $day['date'], 'weekday' => $weekday, 'kwh' => $day['kwh']];
            }
            $week = $date->format('o-\WW');
            $weeks[$week] ??= ['week' => $week, 'start' => $day['date'], 'end' => $day['date'], 'days' => 0, 'kwh' => 0.0, 'bdt' => 0.0];
            $weeks[$week]['end'] = $day['date'];
            $weeks[$week]['days']++;
            $weeks[$week]['kwh'] += $day['kwh'];
            $weeks[$week]['bdt'] += $day['bdt'];
        }
        $weekRows = array_map(static fn (array $w): array => [
            'week' => $w['week'],
            'start' => $w['start'],
            'end' => $w['end'],
            'days' => $w['days'],
            'kwh' => round($w['kwh'], 3),
            'co2_kg' => round($w['kwh'] * $factor, 3),
            'bdt' => round($w['bdt'], 2),
        ], array_values($weeks));

        return [
            'month' => $month,
            'start' => $period['start'],
            'end' => $period['end'],
            'has_data' => $period['has_data'],
            'carbon_factor_kg_per_kwh' => $factor,
            'price_note' => $period['price_note'],
            'totals' => $period['totals'],
            'net' => $period['net'],
            'weeks' => $weekRows,
            'days' => $days,
            'busiest_day' => $busiest,
            'savings' => $period['savings'],
            'alerts' => $period['alerts'],
            'energy_basis' => $period['energy_basis'],
            'by_device' => $period['by_device'],
            'by_floor' => $period['by_floor'],
            'by_room' => $period['by_room'],
            // SCRUM-124: added field only
            'solar' => $this->solar?->period($period['start'] . ' 00:00:00', $period['end'] . ' 23:59:59', $factor),
        ];
    }
}
