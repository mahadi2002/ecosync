<?php
declare(strict_types=1);

namespace App\Devices;

use RuntimeException;

/** The driver refused to cut power to a safety-critical device: the plug stays ON. */
final class LeftOnForSafety extends RuntimeException
{
}
