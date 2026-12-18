<?php
declare(strict_types=1);

namespace App\Devices;

/** Picks the driver for devices.driver: NULL (or an unknown name) is the simulated device. */
final class DriverResolver
{
    private readonly DeviceDriver $simulated;

    /** @param array<string, DeviceDriver> $drivers by devices.driver value */
    public function __construct(private readonly array $drivers, ?DeviceDriver $simulated = null)
    {
        $this->simulated = $simulated ?? new SimulatedDriver();
    }

    public function for(?string $driver): DeviceDriver
    {
        return $driver === null ? $this->simulated : ($this->drivers[$driver] ?? $this->simulated);
    }
}
