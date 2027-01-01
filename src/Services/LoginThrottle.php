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
    /** X4: wrong passwords for one account from everywhere together. Only places its owner never signed in from are held to it. */
    private const MAX_PER_ACCOUNT = 20;
    private const MAX_CODES = 10;

    public function __construct(private readonly LoginAttemptRepository $attempts)
    {
    }

    /**
     * Call before checking the password. The attempt is stored first and counted
     * second, so parallel requests cannot all slip in under the limit.
     *
     * $wholeAccount: also count the wrong passwords from everywhere else. Guessing from many addresses must not lock the
     * owner out, so the caller asks for it only where the owner has another way in (login.php).
     *
     * @return int the stored attempt, for forget()
     */
    public function attempt(string $email, string $ip, bool $wholeAccount = false): int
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
        $everywhere = $wholeAccount ? $this->attempts->recentAnywhere($hash, self::WINDOW_MINUTES) : ['count' => 0, 'wait' => 0];
        if ($everywhere['count'] > self::MAX_PER_ACCOUNT) {
            $this->attempts->remove($id);
            $this->refuse('Too many login attempts for this account from other places. A password reset link lets you in at once', $everywhere['wait']);
        }
        return $id;
    }

    /** The password was not what failed, so this one try does not count. Earlier wrong ones still do. */
    public function forget(int $attempt): void
    {
        $this->attempts->remove($attempt);
    }

    /**
     * Call before checking a sign-in code (SEC-12). Counted for the account from every address: whoever gets here has the
     * password, and a million codes must not be tried from a thousand addresses. A place the owner signed in from has its own count.
     */
    public function attemptCode(int $userId, string $ip, bool $known = true): void
    {
        $hash = self::hash("code:$userId");
        $id = $this->attempts->add($hash, $ip);
        $recent = $known ? $this->attempts->recent($ip, self::WINDOW_MINUTES, $hash) : $this->attempts->recentAnywhere($hash, self::WINDOW_MINUTES);
        if ($recent['count'] > self::MAX_CODES) {
            $this->attempts->remove($id);
            $this->refuse('Too many codes tried', $recent['wait']);
        }
    }

    /** Call before checking a place's caretaker code: counted for the place from every address, and it stops nobody whose phone has the pass. */
    public function attemptCaretaker(int $siteId, string $ip): void
    {
        $hash = self::hash("caretaker:$siteId");
        $id = $this->attempts->add($hash, $ip);
        $recent = $this->attempts->recentAnywhere($hash, self::WINDOW_MINUTES);
        if ($recent['count'] > self::MAX_CODES) {
            $this->attempts->remove($id);
            $this->refuse('Too many codes tried', $recent['wait']);
        }
    }

    public function clearCaretaker(int $siteId, string $ip): void
    {
        $this->clear("caretaker:$siteId", $ip);
    }

    /** Call before looking up an invitation to a place: counted for the account from every address. */
    public function attemptInvite(int $userId, string $ip): void
    {
        $hash = self::hash("invite:$userId");
        $id = $this->attempts->add($hash, $ip);
        $recent = $this->attempts->recentAnywhere($hash, self::WINDOW_MINUTES);
        if ($recent['count'] > self::MAX_CODES) {
            $this->attempts->remove($id);
            $this->refuse('Too many codes tried', $recent['wait']);
        }
    }

    public function clearInvite(int $userId, string $ip): void
    {
        $this->clear("invite:$userId", $ip);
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
