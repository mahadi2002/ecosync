<?php
declare(strict_types=1);

namespace App\Energy;

/**
 * Where one minute of a place's power comes from and goes to (CR-003): solar first, then the
 * battery, then the grid. Pure arithmetic, no database, so every rule of the dispatch is testable.
 *
 * Order, every minute:
 *  1. Solar covers the load directly.
 *  2. Solar left over charges the battery, up to its free room and its charge power.
 *  3. Solar still left over goes to the grid (export) when the place exports; otherwise it is curtailed.
 *  4. Load solar does not cover is taken from the battery only in the peak hours, so the stored
 *     solar replaces the dearest, most strained grid power ("save it for the peak"), down to the
 *     reserve. Everything else comes from the grid (import).
 *
 * Battery: charging keeps CHARGE_EFFICIENCY of what goes in (round-trip losses counted on the way in);
 * charge and discharge power are limited to C_RATE times the size per hour; it never goes below the
 * reserve (RESERVE_SHARE of its size), which is also where it starts each day.
 */
final class EnergyFlow
{
    public const CHARGE_EFFICIENCY = 0.95;
    /** Charge and discharge power per hour, as a share of the battery size (0.5C: a 10 kWh battery moves 5 kW). */
    public const C_RATE = 0.5;
    /** The battery keeps this share of its size for a power cut, and starts the day there. */
    public const RESERVE_SHARE = 0.1;

    /**
     * One minute.
     *
     * @param float $solarW what the panels give, watts
     * @param float $loadW what the place uses, watts
     * @param float $socWh battery charge now, watt-hours
     * @param float $capacityWh battery size, watt-hours (0 = no battery)
     * @return array{solar_w: float, load_w: float, solar_used_w: float, charge_w: float, discharge_w: float,
     *               export_w: float, curtailed_w: float, import_w: float, soc_wh: float}
     */
    public static function minute(float $solarW, float $loadW, float $socWh, float $capacityWh, bool $peak, bool $exports): array
    {
        $solarW = max(0.0, $solarW);
        $loadW = max(0.0, $loadW);
        $capacityWh = max(0.0, $capacityWh);
        $reserveWh = $capacityWh * self::RESERVE_SHARE;
        $socWh = min(max($socWh, $capacityWh > 0 ? $reserveWh : 0.0), $capacityWh);
        $maxPowerW = $capacityWh * self::C_RATE; // W per Wh of size, per hour

        $direct = min($solarW, $loadW);
        $surplus = $solarW - $direct;
        $deficit = $loadW - $direct;

        // In one minute, W of charge add W / 60 Wh (times the efficiency).
        $roomW = ($capacityWh - $socWh) * 60 / self::CHARGE_EFFICIENCY;
        $charge = max(0.0, min($surplus, $maxPowerW, $roomW));
        $export = $exports ? $surplus - $charge : 0.0;
        $curtailed = $surplus - $charge - $export;

        $availableW = max(0.0, ($socWh - $reserveWh) * 60);
        $discharge = $peak ? max(0.0, min($deficit, $maxPowerW, $availableW)) : 0.0;
        $import = $deficit - $discharge;

        $soc = $socWh + $charge * self::CHARGE_EFFICIENCY / 60 - $discharge / 60;

        return [
            'solar_w' => $solarW,
            'load_w' => $loadW,
            'solar_used_w' => $direct,
            'charge_w' => $charge,
            'discharge_w' => $discharge,
            'export_w' => $export,
            'curtailed_w' => $curtailed,
            'import_w' => $import,
            'soc_wh' => min(max($soc, 0.0), $capacityWh),
        ];
    }

    /** The battery's starting charge for a day: its reserve. */
    public static function startOfDayWh(float $capacityWh): float
    {
        return max(0.0, $capacityWh) * self::RESERVE_SHARE;
    }

    /** Whether "H:i" falls in the peak window [start, end); a window that passes midnight wraps. */
    public static function isPeak(string $time, string $start, string $end): bool
    {
        if ($start === $end) {
            return false;
        }
        return $start < $end ? ($time >= $start && $time < $end) : ($time >= $start || $time < $end);
    }

    /**
     * A day's totals from its minutes (each row is one minute).
     *
     * @param list<array<string, mixed>> $minutes rows with solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, import_w and peak
     * @return array{solar_kwh: float, load_kwh: float, solar_used_kwh: float, battery_in_kwh: float, battery_out_kwh: float,
     *               export_kwh: float, import_kwh: float, import_peak_kwh: float, peak_import_kw: float,
     *               self_consumption: float|null, self_sufficiency: float|null}
     */
    public static function totals(array $minutes): array
    {
        $sum = ['solar' => 0.0, 'load' => 0.0, 'used' => 0.0, 'in' => 0.0, 'out' => 0.0, 'export' => 0.0, 'import' => 0.0, 'import_peak' => 0.0];
        $peakImportW = 0.0;
        foreach ($minutes as $m) {
            $sum['solar'] += (float) $m['solar_w'];
            $sum['load'] += (float) $m['load_w'];
            $sum['used'] += (float) $m['solar_used_w'];
            $sum['in'] += (float) $m['charge_w'];
            $sum['out'] += (float) $m['discharge_w'];
            $sum['export'] += (float) $m['export_w'];
            $sum['import'] += (float) $m['import_w'];
            if ((bool) $m['peak']) {
                $sum['import_peak'] += (float) $m['import_w'];
                $peakImportW = max($peakImportW, (float) $m['import_w']);
            }
        }
        $kwh = static fn (float $wattMinutes): float => round($wattMinutes / 60000, 3);
        $solar = $kwh($sum['solar']);
        $load = $kwh($sum['load']);
        // Solar used on the place: directly, or later through the battery.
        $onSite = $kwh($sum['used'] + $sum['out']);
        return [
            'solar_kwh' => $solar,
            'load_kwh' => $load,
            'solar_used_kwh' => $kwh($sum['used']),
            'battery_in_kwh' => $kwh($sum['in']),
            'battery_out_kwh' => $kwh($sum['out']),
            'export_kwh' => $kwh($sum['export']),
            'import_kwh' => $kwh($sum['import']),
            'import_peak_kwh' => $kwh($sum['import_peak']),
            'peak_import_kw' => round($peakImportW / 1000, 3),
            // Share of the solar the place kept (used now or stored), not sold or curtailed.
            'self_consumption' => $solar > 0 ? round(min(1.0, $kwh($sum['used'] + $sum['in']) / $solar), 3) : null,
            'self_sufficiency' => $load > 0 ? round(min(1.0, $onSite / $load), 3) : null,
        ];
    }

    /**
     * Money for a day: grid bought at the normal and the peak price, minus solar sold.
     *
     * @param array{import_kwh: float, import_peak_kwh: float, export_kwh: float} $totals
     * @return array{import_bdt: float, export_bdt: float, net_bdt: float}
     */
    public static function money(array $totals, float $tariff, float $peakTariff, float $exportRate): array
    {
        $offPeak = max(0.0, $totals['import_kwh'] - $totals['import_peak_kwh']);
        $import = round($offPeak * $tariff + $totals['import_peak_kwh'] * $peakTariff, 2);
        $export = round($totals['export_kwh'] * $exportRate, 2);
        return ['import_bdt' => $import, 'export_bdt' => $export, 'net_bdt' => round($import - $export, 2)];
    }
}
