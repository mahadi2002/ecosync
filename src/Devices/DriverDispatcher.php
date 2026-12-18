<?php
declare(strict_types=1);

namespace App\Devices;

use App\Repositories\DeviceDriverRepository;
use App\Repositories\StateChangeListener;
use App\Services\AlertService;
use Throwable;

/**
 * Called after a state change was committed. Looks up the device's driver and applies the state.
 * A failure never undoes the change: it raises one DEVICE_UNREACHABLE alert per device per day.
 */
final class DriverDispatcher implements StateChangeListener
{
    public function __construct(
        private readonly DeviceDriverRepository $devices,
        private readonly DriverResolver $resolver,
        private readonly AlertService $alerts,
    ) {
    }

    public function stateChanged(int $deviceId, string $state): void
    {
        try {
            $driver = $this->devices->driverOf($deviceId);
            if ($driver === null) {
                return;
            }
            $this->resolver->for($driver)->apply($deviceId, $state);
        } catch (Throwable) {
            try {
                $this->alerts->deviceUnreachable($deviceId);
            } catch (Throwable) {
                // The state change is already saved; a failing alert must not break the caller.
            }
        }
    }
}
