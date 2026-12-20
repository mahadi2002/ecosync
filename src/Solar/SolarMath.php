<?php
declare(strict_types=1);

namespace App\Solar;

use App\Devices\EnergyBasis;

/**
 * The arithmetic of rooftop solar (SCRUM-124), with no database, so it can be tested on its own.
 *
 * Estimate: power (kW) = size (kW peak) x radiation (W/m2) / 1000 x performance ratio.
 * A panel's kW rating is measured at 1000 W/m2 of sunlight, so radiation / 1000 is the share of
 * that rating the sun gives right now. The performance ratio is the usual PV way of counting the
 * losses between that ideal and what reaches the sockets (heat, dust, wiring, the inverter): the
 * ratio of the energy a system really delivers to what its rating and the sunlight would give.
 * Well-kept rooftop systems commonly sit around 0.7 to 0.8, so 0.75 is used.
 *
 * Measured: an inverter's watts. Each reading counts until the next one, for at most
 * EnergyBasis::WINDOW_MINUTES (10). In the reports the minutes of an hour that no reading covers
 * are estimated, so a gap is filled in by the estimate rather than lost.
 */
final class SolarMath
{
    public const PERFORMANCE_RATIO = 0.75;

    /** Solar power now in kW; null when the radiation is unknown. Never below 0. */
    public static function estimateKw(float $sizeKw, ?float $wattsPerM2): ?float
    {
        if ($wattsPerM2 === null) {
            return null;
        }
        return max(0.0, $sizeKw * $wattsPerM2 / 1000 * self::PERFORMANCE_RATIO);
    }

    /** Energy in kWh from $minutes of radiation at $wattsPerM2. */
    public static function estimateKwh(float $sizeKw, float $wattsPerM2, int $minutes): float
    {
        return (self::estimateKw($sizeKw, $wattsPerM2) ?? 0.0) * max(0, min(60, $minutes)) / 60;
    }

    /**
     * kWh per hour ("Y-m-d H:00:00") from an inverter's readings, oldest first. See measuredByHour().
     *
     * @param list<array{at: string, watts: float}> $readings "Y-m-d H:i:s"
     * @return array<string, float>
     */
    public static function measuredKwhByHour(array $readings, string $to, ?string $from = null): array
    {
        return array_map(static fn (array $h): float => $h['kwh'], self::measuredByHour($readings, $to, $from));
    }

    /**
     * The energy of an inverter's readings per hour ("Y-m-d H:00:00"), and how many seconds of each
     * hour the readings cover. A reading counts from its time until the next reading, at most
     * WINDOW_MINUTES, and only inside $from..$to. A span that crosses the hour is split between the two
     * hours, so a reading at 10:55 gives 5 minutes to 10:00 and 5 minutes to 11:00.
     *
     * @param list<array{at: string, watts: float}> $readings "Y-m-d H:i:s", oldest first; may start up to
     *        WINDOW_MINUTES before $from (that reading's span into the period counts)
     * @param string $to "Y-m-d H:i:s", the last second of the period
     * @param string|null $from "Y-m-d H:i:s", the first second; null for no lower limit
     * @return array<string, array{kwh: float, seconds: int}>
     */
    public static function measuredByHour(array $readings, string $to, ?string $from = null): array
    {
        $window = EnergyBasis::WINDOW_MINUTES * 60;
        $end = strtotime($to) + 1;
        $begin = $from === null ? PHP_INT_MIN : strtotime($from);
        $out = [];
        foreach ($readings as $i => $r) {
            $at = strtotime($r['at']);
            $next = isset($readings[$i + 1]) ? strtotime($readings[$i + 1]['at']) : PHP_INT_MAX;
            $stop = min($next, $at + $window, $end);
            $start = max($at, $begin);
            while ($start < $stop) {
                $hourStart = strtotime(date('Y-m-d H:00:00', $start));
                $chunkEnd = min($stop, $hourStart + 3600);
                $hour = date('Y-m-d H:00:00', $hourStart);
                $seconds = $chunkEnd - $start;
                $out[$hour] ??= ['kwh' => 0.0, 'seconds' => 0];
                $out[$hour]['kwh'] += $r['watts'] * $seconds / 3_600_000;
                $out[$hour]['seconds'] += $seconds;
                $start = $chunkEnd;
            }
        }
        return $out;
    }

    /**
     * The estimate for the part of an hour the readings do not cover: the hour's radiation for the
     * minutes the clock passed, less the seconds the readings cover. An hour with no readings gets
     * its whole estimate; a fully covered hour gets none.
     */
    public static function uncoveredEstimateKwh(float $sizeKw, float $wattsPerM2, int $minutes, int $coveredSeconds): float
    {
        $seconds = max(0, max(0, min(60, $minutes)) * 60 - max(0, $coveredSeconds));
        return (self::estimateKw($sizeKw, $wattsPerM2) ?? 0.0) * $seconds / 3600;
    }

    /**
     * Where the solar energy went, hour by hour. Solar covers the hour's load first; what is left
     * charges the battery (up to its size) and the battery covers later hours of the same day. The
     * battery starts each day empty and its losses are not counted. Anything else is exported and
     * not counted as grid avoided.
     *
     * @param array<string, array{solar: float, load: float}> $hours keyed "Y-m-d H:00:00"
     * @return array{solar_kwh: float, used_kwh: float, grid_kwh: float}
     */
    public static function flows(array $hours, float $batteryKwh): array
    {
        ksort($hours);
        $solar = 0.0;
        $used = 0.0;
        $grid = 0.0;
        $stored = 0.0;
        $day = null;
        $battery = max(0.0, $batteryKwh);
        foreach ($hours as $hour => $h) {
            if (substr((string) $hour, 0, 10) !== $day) {
                $day = substr((string) $hour, 0, 10);
                $stored = 0.0;
            }
            $direct = min($h['solar'], $h['load']);
            $fromBattery = min($stored, $h['load'] - $direct);
            $stored = min($battery, $stored - $fromBattery + ($h['solar'] - $direct));
            $solar += $h['solar'];
            $used += $direct + $fromBattery;
            $grid += $h['load'] - $direct - $fromBattery;
        }
        return ['solar_kwh' => $solar, 'used_kwh' => $used, 'grid_kwh' => $grid];
    }

    /** "measured" when every kWh was measured, "estimated" when none was, "mixed" otherwise. */
    public static function basis(float $measuredKwh, float $estimatedKwh): string
    {
        if ($measuredKwh > 0 && $estimatedKwh <= 0) {
            return EnergyBasis::MEASURED;
        }
        return $measuredKwh > 0 ? 'mixed' : EnergyBasis::ESTIMATED;
    }
}
