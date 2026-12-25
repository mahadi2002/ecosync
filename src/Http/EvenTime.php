<?php
declare(strict_types=1);

namespace App\Http;

/** Makes two answers take equally long when their time would tell which one it was. */
final class EvenTime
{
    /**
     * More than a sign-up or a reset link needs, with its emails. Rounding up to the next second instead would let a slow
     * one end a second later than a quick one, and so tell them apart.
     */
    private const SECONDS = 2.0;

    /** Waits until the request has taken the same time as every other one. Closes the session first, so no other request waits. */
    public static function hold(): void
    {
        session_write_close();
        $spent = microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT'];
        usleep((int) round(max(0.0, self::SECONDS - $spent) * 1_000_000));
    }
}
