<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 422: the request is well formed, but the account it names cannot take this change (CR-002: make an Admin). */
final class UnprocessableException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(422, $message);
    }
}
