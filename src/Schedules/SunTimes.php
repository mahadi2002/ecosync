<?php
declare(strict_types=1);

namespace App\Schedules;

use App\Env;

/**
 * Sunrise (DAWN) and sunset (DUSK) at the site for one date, for device schedules (SCRUM-121).
 *
 * Worked out with PHP's date_sun_info() from LAT and LON in .env (UIU, Dhaka, by default), in the
 * app's time zone. No network call: it gives the same answer online and offline, and for any
 * simulated date, which a weather forecast only covers for the next few days. For Dhaka on
 * 21 December 2026 it gives 06:34 and 17:17.
 */
final class SunTimes
{
    public function __construct(
        private readonly float $lat,
        private readonly float $lon,
    ) {
    }

    public static function fromEnv(): self
    {
        return new self((float) Env::get('LAT', '23.7978'), (float) Env::get('LON', '90.4497'));
    }

    /**
     * Minutes after midnight on $date (Y-m-d) of DAWN or DUSK. Falls back to 06:00 and 18:00
     * where the sun does not rise or set that day (only near the poles).
     */
    public function minuteOf(string $event, string $date): int
    {
        $noon = strtotime("$date 12:00:00");
        // sunrise and sunset are false or true (not ints) where the sun never sets or never rises.
        $at = $noon === false ? false : date_sun_info($noon, $this->lat, $this->lon)[$event === 'DAWN' ? 'sunrise' : 'sunset'];
        if (!is_int($at)) {
            return $event === 'DAWN' ? 6 * 60 : 18 * 60;
        }
        return (int) date('G', $at) * 60 + (int) date('i', $at);
    }
}
