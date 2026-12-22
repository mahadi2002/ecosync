<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 401: not logged in, or wrong login details. */
final class UnauthorizedException extends HttpException
{
    public function __construct(string $message = 'Please sign in')
    {
        parent::__construct(401, $message);
    }
}
