<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\ClockRepository;
use App\Database;
use App\Exceptions\ValidationException;
use App\Repositories\SimulationRepository;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Yearly energy report (SCRUM-124): the twelve monthly reports of a year side by side. Each month
 * row is taken from MonthlyReportService::report() for that month, and every yearly total is the sum
 * of the month rows, so the year always agrees with its months. Without a year, the year of the
 * simulated day. The header's carbon factor is the months' common value, or null with carbon_factor_varies
 * true when the months use different ones; its price note is that of the months with data.
 */
final class YearlyReportService
{
    public function __construct(
        private readonly MonthlyReportService $months,
        private readonly SimulationRepository $simulation,
    ) {
    }

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null): self
    {
        return new self(MonthlyReportService::create($scope), new SimulationRepository(Database::connection(), (new ClockRepository(Database::connection()))->forScope($scope ?? SpaceScope::everything())));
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
        $nets = [];
        $factors = [];
        $notes = [];
        foreach (range(1, 12) as $m) {
            $month = $this->months->report(sprintf('%04d-%02d', $y, $m));
            $nets[] = $month['net'];
            $factors[] = $month['carbon_factor_kg_per_kwh'];
            $notes += array_fill_keys(explode('; ', $month['price_note']), true);
            $months[] = [
                'month' => $month['month'],
                'has_data' => $month['has_data'],
                'kwh' => $month['totals']['kwh'],
                'co2_kg' => $month['totals']['co2_kg'],
                'bdt' => $month['totals']['bdt'],
                'net_bdt' => $month['net']['bdt'] ?? null,
                'net_days_missing' => count($month['net']['days_missing'] ?? []),
                'measured_kwh' => $month['energy_basis']['measured_kwh'],
                'estimated_kwh' => $month['energy_basis']['estimated_kwh'],
                'solar' => $month['solar']['totals'] ?? null,
            ];
            foreach ($month['solar']['sites'] ?? [] as $site) {
                $sites[$site['site_id']]['site'] ??= ['site_id' => $site['site_id'], 'name' => $site['name'], 'solar_kw' => $site['solar_kw'], 'battery_kwh' => $site['battery_kwh']];
                $sites[$site['site_id']]['months'][] = $site;
            }
        }

        [$factor, $factorVaries] = self::commonValue($factors);
        $sum = static fn (string $key, int $digits): float => round(array_sum(array_column($months, $key)), $digits);
        $solarMonths = array_values(array_filter(array_column($months, 'solar')));
        return [
            'year' => (string) $y,
            'start' => sprintf('%04d-01-01', $y),
            'end' => sprintf('%04d-12-31', $y),
            'has_data' => in_array(true, array_column($months, 'has_data'), true),
            'carbon_factor_kg_per_kwh' => $factor,
            'carbon_factor_varies' => $factorVaries,
            'price_note' => implode('; ', array_filter(array_keys($notes))),
            'totals' => ['kwh' => $sum('kwh', 3), 'co2_kg' => $sum('co2_kg', 3), 'bdt' => $sum('bdt', 2)],
            'net' => self::sumNet($nets, $months),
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

    /**
     * The year's net bill: the months' net bills added up. A month with no net bill at all counts with the cost of
     * its energy, and its days are in days_missing, as a day does in a month.
     *
     * @param list<array<string, mixed>|null> $nets each month's 'net'
     * @param list<array<string, mixed>> $months the month rows
     * @return array<string, mixed>|null
     */
    private static function sumNet(array $nets, array $months): ?array
    {
        $known = array_filter($nets);
        if ($known === []) {
            return null;
        }
        $missing = array_merge(...array_column($known, 'days_missing'));
        $recorded = array_sum(array_column($known, 'days_recorded'));
        $bdt = array_sum(array_map(static fn (array $m): float => $m['net_bdt'] ?? $m['bdt'], $months));
        $sum = static fn (string $key, int $digits): float => round(array_sum(array_column($known, $key)), $digits);
        return [
            'bdt' => $missing !== [] && $recorded === 0 ? null : round($bdt, 2),
            'solar' => in_array(true, array_column($known, 'solar'), true),
            'import_kwh' => $sum('import_kwh', 3),
            'import_bdt' => $sum('import_bdt', 2),
            'export_kwh' => $sum('export_kwh', 3),
            'export_bdt' => $sum('export_bdt', 2),
            'days_recorded' => $recorded,
            'days_missing' => $missing,
            'export_rate' => $known[array_key_first($known)]['export_rate'],
        ];
    }

    /**
     * The value every month shares, and whether the months differ. When they differ the value is null
     * and the header says "varies by month".
     *
     * @param list<float|int|null> $values one per month
     * @return array{0: ?float, 1: bool} the common value, whether it varies
     */
    public static function commonValue(array $values): array
    {
        $distinct = array_values(array_unique(array_map(
            static fn ($v): string => $v === null ? 'null' : (string) (float) $v,
            $values
        )));
        if (count($distinct) !== 1) {
            return [null, count($distinct) > 1];
        }
        return [$values[0] === null ? null : (float) $values[0], false];
    }
}
