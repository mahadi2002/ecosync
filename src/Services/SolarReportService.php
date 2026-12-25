<?php
declare(strict_types=1);

namespace App\Services;

use App\Database;
use App\Devices\EnergyBasis;
use App\Energy\FlowDays;
use App\Repositories\SolarRepository;
use App\Solar\SolarMath;

/**
 * Solar figures for a report period (SCRUM-124), per site and in total: solar kWh, grid kWh avoided
 * (solar used on the site, directly or through the battery), BDT saved at the place's price in the hour the
 * solar was used (App\Energy\Prices), kg CO2 avoided at the report's own carbon factor, and how much of the solar was measured or estimated.
 *
 * One model for both (CALC-9): a day the clock recorded gives exactly the Energy flow card's figures of
 * that day (FlowDays). A day with no flow data goes through the same model hour by hour: the minutes covered by
 * inverter readings use them (SolarMath::measuredByHour), the rest is estimated from the site's size and the
 * radiation saved for that hour, pro rata, and the load is its devices' readings.
 * A day with both adds to measured_kwh and estimated_kwh, so its period is "mixed"; the basis always
 * follows the kWh, and an uncovered night hour (estimate 0) changes nothing.
 * Totals are the sums of the rounded site figures, so a yearly report adding up months matches.
 */
final class SolarReportService
{
    public function __construct(private readonly SolarRepository $solar, private readonly FlowDays $flows)
    {
    }

    /** $scope: the Spaces the report covers (CR-002); none means every site. */
    public static function create(?SpaceScope $scope = null, ?FlowDays $flows = null): self
    {
        return new self(new SolarRepository(null, $scope), $flows ?? FlowDays::create(Database::connection(), $scope));
    }

    /**
     * @param string $from "Y-m-d H:i:s"
     * @param string $to "Y-m-d H:i:s"
     * @return array{performance_ratio: float, sites: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public function period(string $from, string $to, float $carbonFactor): array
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
        $flowDays = $this->flows->days($from, $to);
        $loads = $this->solar->loadKwhByHour($from, $to, array_column($sites, 'id'));
        foreach ($sites as $site) {
            $size = $site['solar_kw'] ?? 0.0;
            $measured = isset($withReadings[$site['id']])
                ? SolarMath::measuredByHour($this->solar->readings($site['id'], $readFrom, $to), $to, $from)
                : [];
            $recorded = $flowDays[$site['id']] ?? [];
            $hours = []; // the days with no flow data: "Y-m-d" => hour => solar and load
            $measuredKwh = 0.0;
            $estimatedKwh = 0.0;
            $solarKwh = 0.0;
            $usedKwh = 0.0;
            $usedPeakKwh = 0.0;
            foreach ($recorded as $day => $flow) {
                $sun = $flow['totals']['solar_kwh'];
                $byInverter = array_sum(array_map(static fn (array $m): float => $m['kwh'],
                    array_filter($measured, static fn (string $hour): bool => str_starts_with($hour, $day), ARRAY_FILTER_USE_KEY)));
                $byInverter = min($sun, $byInverter);
                $measuredKwh += $byInverter;
                $estimatedKwh += $sun - $byInverter;
                $solarKwh += $sun;
                $usedKwh += $flow['totals']['on_site_kwh'];
                $usedPeakKwh += $flow['totals']['on_site_peak_kwh'];
            }
            $add = static function (string $hour, string $what, float $kwh) use (&$hours, $recorded): bool {
                $day = substr($hour, 0, 10);
                if (isset($recorded[$day])) {
                    return false;
                }
                $hours[$day][$hour] ??= ['solar' => 0.0, 'load' => 0.0];
                $hours[$day][$hour][$what] += $kwh;
                return true;
            };
            foreach ($loads[$site['id']] ?? [] as $hour => $kwh) {
                $add($hour, 'load', $kwh);
            }
            foreach ($measured as $hour => $m) {
                $measuredKwh += $add($hour, 'solar', $m['kwh']) ? $m['kwh'] : 0.0;
            }
            foreach ($size > 0 ? $radiation : [] as $hour => $r) {
                $minutes = $site['solar_since'] === null ? $r['minutes']
                    : min($r['minutes'], (int) max(0, 60 - intdiv(max(0, strtotime($site['solar_since']) - strtotime($hour)), 60)));
                $kwh = SolarMath::uncoveredEstimateKwh($size, $r['w_m2'], $minutes, $measured[$hour]['seconds'] ?? 0);
                $estimatedKwh += $add($hour, 'solar', $kwh) ? $kwh : 0.0;
            }
            foreach ($hours as $dayHours) {
                $day = $this->flows->fromHours($dayHours, $site['battery_kwh'] ?? 0.0, $site['id']);
                $solarKwh += $day['solar_kwh'];
                $usedKwh += $day['on_site_kwh'];
                $usedPeakKwh += $day['on_site_peak_kwh'];
            }
            $rows[] = [
                'site_id' => $site['id'],
                'name' => $site['name'],
                'solar_kw' => $site['solar_kw'],
                'battery_kwh' => $site['battery_kwh'],
            ] + self::figures($solarKwh, $usedKwh, $measuredKwh, $estimatedKwh, $this->flows->prices()->cost($site['id'], $usedKwh, $usedPeakKwh), $carbonFactor);
        }
        return ['performance_ratio' => SolarMath::PERFORMANCE_RATIO, 'sites' => $rows, 'totals' => self::sum($rows)];
    }

    /** @return array{solar_kwh: float, grid_avoided_kwh: float, bdt_saved: float, co2_avoided_kg: float, measured_kwh: float, estimated_kwh: float, basis: string} */
    private static function figures(float $solar, float $used, float $measured, float $estimated, float $bdt, float $factor): array
    {
        return [
            'solar_kwh' => round($solar, 3),
            'grid_avoided_kwh' => round($used, 3),
            'bdt_saved' => round($bdt, 2),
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
