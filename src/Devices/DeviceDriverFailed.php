<?php
declare(strict_types=1);

namespace App\Devices;

use RuntimeException;

/** A driver or publisher could not deliver the command to the real device. */
class DeviceDriverFailed extends RuntimeException
{
}
