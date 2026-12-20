<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Exceptions\ValidationException;
use App\Repositories\SimulationRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Yearly energy report (SCRUM-124): the twelve monthly reports of a year side by side. Each month
 * row is taken from MonthlyReportService::report() for that month, and every yearly total is the sum
 * of the month rows, so the year always agrees with its months. Without a year, the year of the
 * simulated day.
 */
final class YearlyReportService
{
    public function __construct(
        private readonly MonthlyReportService $months,
        private readonly SimulationRepository $simulation,
    ) {
    }

    public static function create(): self
    {
        return new self(MonthlyReportService::create(), new SimulationRepository(Database::connection()));
    }

    /** @throws ValidationException 400 for anything but a year from 2020 to 2100 */
    public static function parseYear(string $year): int
    {
        // \z, not $: "$" would let a trailing newline through.
        if (!preg_match('/^(20(?:2\d|[3-9]\d)|2100)\z/', $year)) {
            throw new ValidationException('Year must look like 2026 (2020 to 2100).');
        }
        return (int) $year;
    }

    /**
     * @return array<string, mixed>
     * @throws ValidationException 400 for a bad year
     */
    public function report(?string $year): array
    {
        $year ??= substr(MonthlyReportService::monthOf(
            $this->simulation->scenarioAndTime()['sim_time'] ?? null,
            new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka'))
        ), 0, 4);
        $y = self::parseYear($year);

        $months = [];
        $sites = [];
        $factor = null;
        $tariff = null;
        foreach (range(1, 12) as $m) {
            $month = $this->months->report(sprintf('%04d-%02d', $y, $m));
            $factor ??= $month['carbon_factor_kg_per_kwh'];
            $tariff ??= $month['tariff_bdt_per_kwh'];
            $months[] = [
                'month' => $month['month'],
                'has_data' => $month['has_data'],
                'kwh' => $month['totals']['kwh'],
                'co2_kg' => $month['totals']['co2_kg'],
                'bdt' => $month['totals']['bdt'],
                'measured_kwh' => $month['energy_basis']['measured_kwh'],
                'estimated_kwh' => $month['energy_basis']['estimated_kwh'],
                'solar' => $month['solar']['totals'] ?? null,
            ];
            foreach ($month['solar']['sites'] ?? [] as $site) {
                $sites[$site['site_id']]['site'] ??= ['site_id' => $site['site_id'], 'name' => $site['name'], 'solar_kw' => $site['solar_kw'], 'battery_kwh' => $site['battery_kwh']];
                $sites[$site['site_id']]['months'][] = $site;
            }
        }

        $sum = static fn (string $key, int $digits): float => round(array_sum(array_column($months, $key)), $digits);
        $solarMonths = array_values(array_filter(array_column($months, 'solar')));
        return [
            'year' => (string) $y,
            'start' => sprintf('%04d-01-01', $y),
            'end' => sprintf('%04d-12-31', $y),
            'has_data' => in_array(true, array_column($months, 'has_data'), true),
            'carbon_factor_kg_per_kwh' => $factor,
            'tariff_bdt_per_kwh' => $tariff,
            'totals' => ['kwh' => $sum('kwh', 3), 'co2_kg' => $sum('co2_kg', 3), 'bdt' => $sum('bdt', 2)],
            'energy_basis' => ['measured_kwh' => $sum('measured_kwh', 3), 'estimated_kwh' => $sum('estimated_kwh', 3)],
            'months' => $months,
            'solar' => [
                'totals' => $solarMonths === [] ? null : SolarReportService::sum($solarMonths),
                'sites' => array_map(
                    static fn (array $s): array => $s['site'] + SolarReportService::sum($s['months']),
                    array_values($sites)
                ),
            ],
        ];
    }
}
