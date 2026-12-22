<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\TooManyRequestsException;
use App\Repositories\LoginAttemptRepository;

/**
 * Limits sign-ups per network address (audit M4): each one costs a bcrypt hash and a database row.
 * The same limit, counted apart, covers account recovery (CR-006): each request may send an email.
 * Uses the login_attempts table with a marker in place of an email hash; LoginThrottle leaves those
 * rows out of its own count, so sign-ups never lock anyone out of logging in.
 */
final class SignupThrottle
{
    /** The same window as LoginThrottle, whose clean-up removes rows older than it. */
    private const WINDOW_MINUTES = 15;
    /** Generous, because a whole room on one Wi-Fi may sign up at a demo. */
    private const MAX_PER_IP = 20;
    public const SIGNUP = 'signup';
    public const RECOVERY = 'recovery';
    private const WORDS = [self::SIGNUP => 'sign-ups', self::RECOVERY => 'requests'];

    public function __construct(private readonly LoginAttemptRepository $attempts)
    {
    }

    /** The marker row stored for a sign-up; no email hashes to it (an email has an @). */
    public static function marker(string $kind = self::SIGNUP): string
    {
        return hash('sha256', $kind);
    }

    /** Call before creating the account. Stored first and counted second, like LoginThrottle. */
    public function attempt(string $ip, string $kind = self::SIGNUP): void
    {
        $id = $this->attempts->add(self::marker($kind), $ip);
        $recent = $this->attempts->recent($ip, self::WINDOW_MINUTES, self::marker($kind));
        if ($recent['count'] > self::MAX_PER_IP) {
            $this->attempts->remove($id);
            $wait = max(1, $recent['wait']);
            $minutes = (int) ceil($wait / 60);
            throw new TooManyRequestsException(
                'Too many ' . self::WORDS[$kind] . " from this network. Try again in $minutes " . ($minutes === 1 ? 'minute' : 'minutes'),
                $wait
            );
        }
    }
}
