<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 429: too many tries. bootstrap.php sends $retryAfter as the Retry-After header. */
final class TooManyRequestsException extends HttpException
{
    public function __construct(string $message, public readonly int $retryAfter)
    {
        parent::__construct(429, $message);
    }
}
