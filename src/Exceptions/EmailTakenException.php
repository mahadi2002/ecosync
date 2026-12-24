<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 409 inside the app. The sign-up page never says it, or anybody could ask which addresses have an account (SEC-11). */
final class EmailTakenException extends HttpException
{
    public function __construct()
    {
        parent::__construct(409, 'This email is already registered');
    }
}
