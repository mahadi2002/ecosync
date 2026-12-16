<?php
declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** An error the client is allowed to read. The code is the HTTP status. */
class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message, $status);
    }
}
