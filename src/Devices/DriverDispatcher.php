<?php
declare(strict_types=1);

namespace App\Devices;

use App\Repositories\DeviceDriverRepository;
use App\Repositories\StateChangeListener;
use App\Services\AlertService;
use Throwable;

/**
 * Called after a state change was committed. Looks up the device's driver and applies the
 * device's CURRENT state (not the one reported: two changes close together may arrive late or
 * out of order, and the database is the truth).
 *
 * A driver failure never undoes the change: it raises one DEVICE_UNREACHABLE alert per device per
 * day. After the first failure in this instance (one request) later devices are not tried, so
 * a dead broker costs one timeout, not one per device; they still get their alert.
 * Anything that is not a driver failure (a database error, a missing migration) is logged, not
 * alerted as "did not answer". Nothing is ever thrown out of here.
 */
final class DriverDispatcher implements StateChangeListener
{
    private bool $brokerFailed = false;

    public function __construct(
        private readonly DeviceDriverRepository $devices,
        private readonly DriverResolver $resolver,
        private readonly AlertService $alerts,
    ) {
    }

    public function stateChanged(int $deviceId, string $state): void
    {
        try {
            $current = $this->devices->current($deviceId);
            if ($current === null || $current['driver'] === null) {
                return;
            }
            if ($this->brokerFailed) {
                $this->alerts->deviceUnreachable($deviceId);
                return;
            }
            $this->resolver->for($current['driver'])->apply($deviceId, $current['state']);
        } catch (LeftOnForSafety) {
            $this->raise(fn () => $this->alerts->leftOnForSafety($deviceId));
        } catch (DeviceDriverFailed) {
            $this->brokerFailed = true;
            $this->raise(fn () => $this->alerts->deviceUnreachable($deviceId));
        } catch (Throwable $e) {
            error_log('EcoSync device driver: ' . $e::class . ': ' . $e->getMessage());
        }
    }

    /** @param callable(): void $alert */
    private function raise(callable $alert): void
    {
        try {
            $alert();
        } catch (Throwable $e) {
            error_log('EcoSync device driver alert: ' . $e::class . ': ' . $e->getMessage());
        }
    }
}
