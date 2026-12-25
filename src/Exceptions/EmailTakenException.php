<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 409 inside the app. The sign-up page does not say it, and a sign-in right after answers as for a new account (SEC-11, SignupEcho). */
final class EmailTakenException extends HttpException
{
    public function __construct()
    {
        parent::__construct(409, 'This email is already registered');
    }
}
