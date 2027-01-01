<?php
declare(strict_types=1);

namespace App\Http;

use App\Models\User;

final class Session
{
    public const NAME = 'ecosync_session';

    /**
     * [idle seconds, seconds in all]: a User's sign-in ends after 7 days without use and after 30 days whatever happens.
     * It survives closing the browser, which a phone does by itself all day. The Super Admin and Admins can change
     * other people's accounts, so theirs is shorter: 24 idle hours, 7 days in all.
     */
    private const USER_LIMITS = [604800, 2592000];
    private const MANAGER_LIMITS = [86400, 604800];
    private const CODE_SECONDS = 600;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name(self::NAME);
        $folder = self::folder();
        session_start(($folder === null ? [] : ['save_path' => $folder]) + [
            'gc_maxlifetime' => self::USER_LIMITS[0],
            'cookie_lifetime' => self::USER_LIMITS[1], // the limits above end a sign-in, not the cookie
            'gc_probability' => 1,              // shared hosts switch PHP's own clean-up off
            'gc_divisor' => 100,
            'use_strict_mode' => true,          // refuse session IDs the server did not create
            'use_only_cookies' => true,
            'cookie_httponly' => true,          // page JS cannot read the cookie
            'cookie_samesite' => 'Lax',
            'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
        ]);
    }

    /**
     * The app's own session folder, outside the web root. In PHP's shared folder the host, or another
     * site with a shorter limit, deletes the files early. Null (PHP's folder) when it cannot be written.
     */
    private static function folder(): ?string
    {
        $folder = dirname(__DIR__, 2) . '/var/sessions';
        if (!is_dir($folder)) {
            @mkdir($folder, 0700, true);
        }
        return is_dir($folder) && is_writable($folder) ? $folder : null;
    }

    public static function logIn(User $user): void
    {
        self::start();
        // New ID at login, so an ID planted before login is useless (session fixation).
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $user->id, 'password_stamp' => self::passwordStamp($user->passwordHash), 'since' => time(), 'seen' => time(),
            'manager' => $user->isAccountManager(), 'version' => $user->sessionVersion];
    }

    /** The password was right and the account has a sign-in code: nobody is signed in until the code comes, within 10 minutes. */
    public static function awaitCode(User $user): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION = ['csrf_token' => self::csrfToken(), 'code_for' => $user->id, 'code_until' => time() + self::CODE_SECONDS,
            'password_stamp' => self::passwordStamp($user->passwordHash), 'version' => $user->sessionVersion];
    }

    /** The account whose code this session waits for, or null. */
    public static function codeFor(): ?int
    {
        return ($_SESSION['code_until'] ?? 0) >= time() ? $_SESSION['code_for'] ?? null : null;
    }

    /** Keeps the new authenticator key until a code shows that the app has it. $key null: forgets it. */
    public static function keepCodeKey(?string $key): void
    {
        $_SESSION['code_key'] = $key === null ? null : [$key, time() + self::CODE_SECONDS];
    }

    public static function codeKey(): ?string
    {
        [$key, $until] = $_SESSION['code_key'] ?? [null, 0];
        return $until >= time() ? $key : null;
    }

    /** False for a session from before the account was switched off (AUS-02). One from before this check counts as version 0. */
    public static function matchesVersion(User $user): bool
    {
        return ($_SESSION['version'] ?? 0) === $user->sessionVersion;
    }

    /**
     * SCRUM-108: true while the account still has the password this session logged in with.
     * A session from before a password change (or from before this check existed) fails.
     */
    public static function matchesPassword(string $passwordHash): bool
    {
        $stamp = $_SESSION['password_stamp'] ?? null;
        return is_string($stamp) && hash_equals(self::passwordStamp($passwordHash), $stamp);
    }

    /** False when a User's session is still open after that person was made an Admin: it has the longer limits. */
    public static function fitsRole(User $user): bool
    {
        return !$user->isAccountManager() || ($_SESSION['manager'] ?? true);
    }

    /** A digest of the hash, so the session store never holds the hash itself. */
    private static function passwordStamp(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    public static function logOut(): void
    {
        self::start();
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /** The shared place the pages show (api/sharing.php); null: the User's own. Whether it is still shared is checked on every use. */
    public static function view(?int $siteId): void
    {
        $_SESSION['viewed'] = $siteId;
    }

    public static function viewed(): ?int
    {
        return isset($_SESSION['viewed']) ? (int) $_SESSION['viewed'] : null;
    }

    public static function userId(): ?int
    {
        if (isset($_SESSION['user_id'])) {
            // A session from before these limits has no times: they count from now.
            [$idle, $max] = ($_SESSION['manager'] ?? true) ? self::MANAGER_LIMITS : self::USER_LIMITS;
            $now = time();
            if ($now - ($_SESSION['since'] ??= $now) > $max || $now - ($_SESSION['seen'] ?? $now) > $idle) {
                self::logOut();
            } else {
                $_SESSION['seen'] = $now;
            }
        }
        return $_SESSION['user_id'] ?? null;
    }

    /** True when $sent is this session's form token. A visitor without a session has none, and gets no session here. */
    public static function isCsrfToken(string $sent): bool
    {
        $token = $_SESSION['csrf_token'] ?? null;
        // hash_equals takes the same time for any wrong token, so timing gives nothing away.
        return is_string($token) && hash_equals($token, $sent);
    }

    /** This browser, for a QR check-in without an account (SEC-02). Only the digest leaves the session. */
    public static function visitor(): string
    {
        self::start(); // a guest who only reads has no session
        return hash('sha256', $_SESSION['visitor'] ??= bin2hex(random_bytes(16)));
    }

    /** Starts the session of a visitor who has none: the pages ask for the token before a sign-in, a sign-up or a reset. */
    public static function csrfToken(): string
    {
        self::start();
        return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    }
}
