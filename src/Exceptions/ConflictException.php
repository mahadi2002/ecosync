<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 409: the request clashes with the current data. */
final class ConflictException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(409, $message);
    }
}
