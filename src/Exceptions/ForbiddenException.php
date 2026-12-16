<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 403: logged in, but not allowed to do this. */
final class ForbiddenException extends HttpException
{
    public function __construct(string $message = 'You are not allowed to do this')
    {
        parent::__construct(403, $message);
    }
}
