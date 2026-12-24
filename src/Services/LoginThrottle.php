<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\TooManyRequestsException;
use App\Repositories\LoginAttemptRepository;

/** Limits password guessing (NFR-01). Failed logins count, successful ones do not. */
final class LoginThrottle
{
    private const WINDOW_MINUTES = 15;
    private const MAX_PER_EMAIL = 5;
    /** Higher, because a whole lab can share one campus IP. */
    private const MAX_PER_IP = 30;
    private const MAX_CODES = 10;

    public function __construct(private readonly LoginAttemptRepository $attempts)
    {
    }

    /**
     * Call before checking the password. The attempt is stored first and counted
     * second, so parallel requests cannot all slip in under the limit.
     */
    public function attempt(string $email, string $ip): void
    {
        $hash = self::hash($email);
        $id = $this->attempts->add($hash, $ip);
        $perEmail = $this->attempts->recent($ip, self::WINDOW_MINUTES, $hash);
        $perIp = $this->attempts->recent($ip, self::WINDOW_MINUTES, null, [SignupThrottle::marker(), SignupThrottle::marker(SignupThrottle::RECOVERY)]);

        $wait = max(
            $perEmail['count'] > self::MAX_PER_EMAIL ? $perEmail['wait'] : 0,
            $perIp['count'] > self::MAX_PER_IP ? $perIp['wait'] : 0
        );
        if ($perEmail['count'] > self::MAX_PER_EMAIL || $perIp['count'] > self::MAX_PER_IP) {
            $this->attempts->remove($id); // a refused try must not make the wait longer
            $this->refuse('Too many login attempts', $wait);
        }
    }

    /**
     * Call before checking a sign-in code (SEC-12). Counted for the account from every address: whoever gets here has the
     * password, and a million codes must not be tried from a thousand addresses.
     */
    public function attemptCode(int $userId, string $ip): void
    {
        $hash = self::hash("code:$userId");
        $id = $this->attempts->add($hash, $ip);
        $recent = $this->attempts->recentAnywhere($hash, self::WINDOW_MINUTES);
        if ($recent['count'] > self::MAX_CODES) {
            $this->attempts->remove($id);
            $this->refuse('Too many codes tried', $recent['wait']);
        }
    }

    public function clearCode(int $userId, string $ip): void
    {
        $this->clear("code:$userId", $ip);
    }

    private function refuse(string $why, int $wait): never
    {
        $minutes = (int) ceil(max(1, $wait) / 60);
        throw new TooManyRequestsException("$why. Try again in $minutes " . ($minutes === 1 ? 'minute' : 'minutes'), max(1, $wait));
    }

    /** Call after a successful login. */
    public function clear(string $email, string $ip): void
    {
        $this->attempts->clear(self::hash($email), $ip, self::WINDOW_MINUTES);
    }

    private static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
