<?php
declare(strict_types=1);

namespace App\Http;

/** Makes two answers take equally long when their time would tell which one it was. */
final class EvenTime
{
    /** Waits until the request has taken a whole number of seconds. Closes the session first, so no other request waits. */
    public static function toWholeSecond(): void
    {
        session_write_close();
        $spent = microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT'];
        usleep((int) round((ceil($spent) - $spent) * 1_000_000));
    }
}
