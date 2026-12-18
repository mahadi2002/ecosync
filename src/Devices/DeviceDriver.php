<?php
declare(strict_types=1);

namespace App\Devices;

/**
 * Carries a device state change to the real device (SCRUM-93). The database is the truth;
 * a driver only mirrors a change that already happened. apply() throws when the device
 * could not be reached, and the caller treats that as an alert, never as a rollback.
 */
interface DeviceDriver
{
    /** @param string $state ON, OFF, PAUSED or THROTTLED, the new state of the device */
    public function apply(int $deviceId, string $state): void;
}
