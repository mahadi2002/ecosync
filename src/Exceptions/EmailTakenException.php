<?php
declare(strict_types=1);

namespace App\Exceptions;

/** 409 inside the app. The sign-up page does not say it (SEC-11). A sign-in right after still differs: only a new account is "waiting for approval". */
final class EmailTakenException extends HttpException
{
    public function __construct()
    {
        parent::__construct(409, 'This email is already registered');
    }
}
