<?php
declare(strict_types=1);

namespace App;

/**
 * APP_MODE in .env (CR-001, SCRUM-98).
 * simulation (default): the clock is the simulated day the dashboard plays, as on the lab laptop.
 * live: the clock is the real clock. A cron job (bin/live-tick.php) moves it every minute, so the
 * rules run with nobody watching; devices with a real sensor use its readings, the others the scenario.
 */
final class AppMode
{
    public const SIMULATION = 'simulation';
    public const LIVE = 'live';
    /** A sensor that has not reported for this long counts as silent: no energy is counted for its device, and its room falls back to the scenario. */
    public const SENSOR_SILENT_MINUTES = 10;

    public static function isLive(): bool
    {
        return Env::get('APP_MODE', self::SIMULATION) === self::LIVE;
    }
}
