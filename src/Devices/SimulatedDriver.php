<?php
declare(strict_types=1);

namespace App\Devices;

/** The default (devices.driver is NULL): nothing to do, the database row is the device. */
final class SimulatedDriver implements DeviceDriver
{
    public function apply(int $deviceId, string $state): void
    {
    }
}
