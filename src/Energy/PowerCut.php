<?php
declare(strict_types=1);

namespace App\Energy;

/**
 * A place without a grid (load-shedding): which devices stay on, where one minute of power then comes from, and how
 * long the battery lasts. Pure arithmetic, no database, like EnergyFlow.
 *
 * Without a grid nothing is bought and nothing is sold. The sun runs the load and charges the battery; the battery
 * gives the rest, down to empty: this is the power cut its reserve was kept for. It gives at most EnergyFlow::C_RATE
 * times its size. What neither can give is "unserved": those devices have no power.
 */
final class PowerCut
{
    /** Kept on when the owner has not chosen: light, moving air and cold food. Safety-critical devices always are. */
    private const KEEP = ['LIGHTING', 'FAN', 'REFRIGERATION'];

    /** @param string|null $choice devices.in_power_cut: KEEP, SHED or null for the default */
    public static function keeps(string $category, bool $safetyCritical, ?string $choice): bool
    {
        return $safetyCritical || ($choice === null ? in_array($category, self::KEEP, true) : $choice === 'KEEP');
    }

    /** Whether the grid is down at $at, both in the time of the place (Y-m-d H:i:s). */
    public static function isDown(?string $since, string $at): bool
    {
        return $since !== null && $at >= substr($since, 0, 16) . ':00'; // minutes are stored on the minute
    }

    /**
     * One minute without a grid, in the shape of EnergyFlow::minute() plus unserved_w.
     *
     * @return array{solar_w: float, load_w: float, solar_used_w: float, charge_w: float, discharge_w: float,
     *               export_w: float, curtailed_w: float, import_w: float, soc_wh: float, unserved_w: float}
     */
    public static function minute(float $solarW, float $loadW, float $socWh, float $capacityWh): array
    {
        $solarW = max(0.0, $solarW);
        $loadW = max(0.0, $loadW);
        $capacityWh = max(0.0, $capacityWh);
        $socWh = min(max($socWh, 0.0), $capacityWh);
        $maxPowerW = $capacityWh * EnergyFlow::C_RATE;

        $direct = min($solarW, $loadW);
        $charge = min($solarW - $direct, $maxPowerW, ($capacityWh - $socWh) * 60 / EnergyFlow::CHARGE_EFFICIENCY);
        $discharge = min($loadW - $direct, $maxPowerW, $socWh * 60);
        return [
            'solar_w' => $solarW,
            'load_w' => $loadW,
            'solar_used_w' => $direct,
            'charge_w' => $charge,
            'discharge_w' => $discharge,
            'export_w' => 0.0,
            'curtailed_w' => $solarW - $direct - $charge,
            'import_w' => 0.0,
            'soc_wh' => min(max($socWh + $charge * EnergyFlow::CHARGE_EFFICIENCY / 60 - $discharge / 60, 0.0), $capacityWh),
            'unserved_w' => $loadW - $direct - $discharge,
        ];
    }

    /**
     * How many minutes the battery runs $loadW with no sun. 0 when the load is more than the battery can give at
     * once (an inverter trips then), null when there is no load.
     */
    public static function runtimeMinutes(float $loadW, float $socWh, float $capacityWh): ?int
    {
        if ($loadW <= 0) {
            return null;
        }
        return $loadW > $capacityWh * EnergyFlow::C_RATE ? 0 : (int) floor($socWh / $loadW * 60);
    }
}
