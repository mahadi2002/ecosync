<?php
declare(strict_types=1);

namespace App\External;

use RuntimeException;

/** A weather or carbon API call failed: network error, timeout, non-200 answer or bad JSON. */
final class ExternalFetchException extends RuntimeException
{
}
