<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 400: the input is missing or not valid. */
final class ValidationException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(400, $message);
    }
}
