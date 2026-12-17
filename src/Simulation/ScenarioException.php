<?php
declare(strict_types=1);

namespace App\Simulation;

use RuntimeException;

/** A scenario file is missing, too big or has a bad row. The message names the line. */
final class ScenarioException extends RuntimeException
{
}
