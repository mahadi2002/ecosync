<?php
declare(strict_types=1);

namespace App\Mail;

/** Sends one plain-text email. False if it was not handed over; the caller must not show that to a stranger. */
interface Mailer
{
    public function send(string $to, string $subject, string $text): bool;
}
