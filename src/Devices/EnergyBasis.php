<?php
declare(strict_types=1);

namespace App\Devices;

use App\AppMode;
use DateTimeImmutable;

/**
 * Whether a device's energy is measured or estimated (SCRUM-111). A label's watts are a maximum,
 * so energy worked out from rated watts is an estimate. A real sensor's readings are measured.
 * The window is the same as the one after which a sensor counts as silent (AppMode).
 */
final class EnergyBasis
{
    public const MEASURED = 'measured';
    public const ESTIMATED = 'estimated';
    public const WINDOW_MINUTES = AppMode::SENSOR_SILENT_MINUTES;

    /** Now: measured when its sensor reported in the last WINDOW_MINUTES minutes. */
    public static function now(?string $sensorSeenAt, DateTimeImmutable $now): string
    {
        $since = $now->modify('-' . self::WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        return $sensorSeenAt !== null && $sensorSeenAt !== '' && $sensorSeenAt >= $since ? self::MEASURED : self::ESTIMATED;
    }

    /**
     * For a report period ("Y-m-d H:i:s" bounds): measured when the sensor's last report falls inside
     * the period (or within WINDOW_MINUTES after it). Only the last report is kept, so a sensor that
     * still reports today makes an older period read as estimated: it errs on the side of "estimated".
     */
    public static function forPeriod(?string $sensorSeenAt, string $from, string $to): string
    {
        if ($sensorSeenAt === null || $sensorSeenAt === '') {
            return self::ESTIMATED;
        }
        $end = (new DateTimeImmutable($to))->modify('+' . self::WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        return $sensorSeenAt >= $from && $sensorSeenAt <= $end ? self::MEASURED : self::ESTIMATED;
    }
}
