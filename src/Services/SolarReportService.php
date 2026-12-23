<?php
declare(strict_types=1);

namespace App\Services;

use App\Devices\EnergyBasis;
use App\Repositories\SolarRepository;
use App\Solar\SolarMath;

/**
 * Solar figures for a report period (SCRUM-124), per site and in total: solar kWh, grid kWh avoided
 * (solar used on the site, directly or through the battery), BDT saved and kg CO2 avoided at the
 * report's own tariff and carbon factor, and how much of the solar was measured or estimated.
 *
 * Hour by hour: the minutes covered by inverter readings use them (measured, SolarMath::measuredByHour);
 * the rest of the hour is estimated from the site's size and the radiation saved for that hour, pro
 * rata. An hour partly covered adds to both measured_kwh and estimated_kwh, so a period holding one is
 * "mixed"; the basis always follows the kWh, and an uncovered night hour (estimate 0) changes nothing. The site's load is its devices' energy_readings.
 * Totals are the sums of the rounded site figures, so a yearly report adding up months matches.
 */
final class SolarReportService
{
    public function __construct(private readonly SolarRepository $solar)
    {
    }

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null): self
    {
        return new self(new SolarRepository(null, $scope));
    }

    /**
     * @param string $from "Y-m-d H:i:s"
     * @param string $to "Y-m-d H:i:s"
     * @return array{performance_ratio: float, sites: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function period(string $from, string $to, float $tariff, float $carbonFactor): array
    {
        $radiation = $this->solar->radiationHours($from, $to);
        // A reading up to WINDOW_MINUTES before the period still covers its first minutes.
        $readFrom = date('Y-m-d H:i:s', strtotime($from) - EnergyBasis::WINDOW_MINUTES * 60);
        $withReadings = array_flip($this->solar->sitesWithReadings($readFrom, $to));
        $rows = [];
        $sites = array_values(array_filter(
            $this->solar->sites(),
            static fn (array $s): bool => ($s['solar_kw'] ?? 0.0) > 0 || isset($withReadings[$s['id']]),
        ));
        $loads = $this->solar->loadKwhByHour($from, $to, array_column($sites, 'id'));
        foreach ($sites as $site) {
            $size = $site['solar_kw'] ?? 0.0;
            $measured = isset($withReadings[$site['id']])
                ? SolarMath::measuredByHour($this->solar->readings($site['id'], $readFrom, $to), $to, $from)
                : [];
            $hours = [];
            $measuredKwh = 0.0;
            $estimatedKwh = 0.0;
            foreach ($loads[$site['id']] ?? [] as $hour => $kwh) {
                $hours[$hour] = ['solar' => 0.0, 'load' => $kwh];
            }
            foreach ($measured as $hour => $m) {
                $measuredKwh += $m['kwh'];
                $hours[$hour] = ['solar' => $m['kwh'], 'load' => $hours[$hour]['load'] ?? 0.0];
            }
            if ($size > 0) {
                foreach ($radiation as $hour => $r) {
                    $kwh = SolarMath::uncoveredEstimateKwh($size, $r['w_m2'], $r['minutes'], $measured[$hour]['seconds'] ?? 0);
                    $estimatedKwh += $kwh;
                    $hours[$hour] = [
                        'solar' => ($hours[$hour]['solar'] ?? 0.0) + $kwh,
                        'load' => $hours[$hour]['load'] ?? 0.0,
                    ];
                }
            }
            $flows = SolarMath::flows($hours, $site['battery_kwh'] ?? 0.0);
            $rows[] = [
                'site_id' => $site['id'],
                'name' => $site['name'],
                'solar_kw' => $site['solar_kw'],
                'battery_kwh' => $site['battery_kwh'],
            ] + self::figures($flows['solar_kwh'], $flows['used_kwh'], $measuredKwh, $estimatedKwh, $tariff, $carbonFactor);
        }
        return ['performance_ratio' => SolarMath::PERFORMANCE_RATIO, 'sites' => $rows, 'totals' => self::sum($rows)];
    }

    /** @return array{solar_kwh: float, grid_avoided_kwh: float, bdt_saved: float, co2_avoided_kg: float, measured_kwh: float, estimated_kwh: float, basis: string} */
    private static function figures(float $solar, float $used, float $measured, float $estimated, float $tariff, float $factor): array
    {
        return [
            'solar_kwh' => round($solar, 3),
            'grid_avoided_kwh' => round($used, 3),
            'bdt_saved' => round($used * $tariff, 2),
            'co2_avoided_kg' => round($used * $factor, 3),
            'measured_kwh' => round($measured, 3),
            'estimated_kwh' => round($estimated, 3),
            'basis' => SolarMath::basis($measured, $estimated),
        ];
    }

    /**
     * Adds up rows of solar figures (sites of one period, or months of a year).
     *
     * @param list<array<string, mixed>> $rows each with the keys of figures()
     * @return array{solar_kwh: float, grid_avoided_kwh: float, bdt_saved: float, co2_avoided_kg: float, measured_kwh: float, estimated_kwh: float, basis: string}
     */
    public static function sum(array $rows): array
    {
        $total = static fn (string $key, int $digits): float => round(array_sum(array_map(static fn (array $r): float => (float) $r[$key], $rows)), $digits);
        $measured = $total('measured_kwh', 3);
        $estimated = $total('estimated_kwh', 3);
        return [
            'solar_kwh' => $total('solar_kwh', 3),
            'grid_avoided_kwh' => $total('grid_avoided_kwh', 3),
            'bdt_saved' => $total('bdt_saved', 2),
            'co2_avoided_kg' => $total('co2_avoided_kg', 3),
            'measured_kwh' => $measured,
            'estimated_kwh' => $estimated,
            'basis' => SolarMath::basis($measured, $estimated),
        ];
    }
}
