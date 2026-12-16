<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 404: the record does not exist. */
final class NotFoundException extends HttpException
{
    public function __construct(string $message = 'Not found')
    {
        parent::__construct(404, $message);
    }
}
