<?php
declare(strict_types=1);

namespace App\Charging;

/**
 * "20 kWh in the car by 21:00": may the charger still wait? Pure arithmetic, no database.
 *
 * slack = minutes until the time - minutes the missing kWh take at the charger's power. While there is slack the
 * carbon, peak and solar rules decide as always. When only MARGIN_MINUTES of it are left the charger must run, whatever
 * the grid is like, and because the missing kWh shrink as fast as the time does, it then runs until the car is ready.
 */
final class ReadyBy
{
    /** The clock may move 15 minutes at once (SimulationEngine::PASS_SECONDS), so this much slack is never used up. */
    public const MARGIN_MINUTES = 15;

    public static function minutesNeeded(float $missingKwh, float $watts): int
    {
        return $missingKwh <= 0 ? 0 : ($watts <= 0 ? PHP_INT_MAX : (int) ceil($missingKwh / ($watts / 1000) * 60));
    }

    public static function mustRun(float $missingKwh, float $watts, string $now, string $readyAt): bool
    {
        $minutesLeft = intdiv(strtotime($readyAt) - strtotime($now), 60);
        return $missingKwh > 0 && $minutesLeft > 0 && $minutesLeft - self::minutesNeeded($missingKwh, $watts) <= self::MARGIN_MINUTES;
    }

    /** What the charger can give at most until the time: a larger wish is told so at once, not at the deadline. */
    public static function reachableKwh(float $watts, string $now, string $readyAt): float
    {
        return round(max(0, strtotime($readyAt) - strtotime($now)) / 3600 * $watts / 1000, 2);
    }

    /** The next time the clock of the place shows "H:i": today, or tomorrow when that is past. */
    public static function next(string $now, string $time): string
    {
        $today = substr($now, 0, 10) . " $time:00";
        return $today > $now ? $today : date('Y-m-d H:i:s', strtotime("$today +1 day"));
    }
}
