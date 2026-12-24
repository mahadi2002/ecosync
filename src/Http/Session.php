<?php
declare(strict_types=1);

namespace App\Http;

final class Session
{
    /** A sign-in ends after 12 idle hours, or when the browser closes. PHP's default is 24 minutes. */
    private const IDLE_SECONDS = 43200;

    /** Whatever happens, a sign-in ends after 7 days: a stolen or forgotten session does not live for ever. */
    private const MAX_SECONDS = 604800;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('ecosync_session');
        $folder = self::folder();
        session_start(($folder === null ? [] : ['save_path' => $folder]) + [
            'gc_maxlifetime' => self::IDLE_SECONDS,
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

    public static function logIn(int $userId, string $passwordHash): void
    {
        // New ID at login, so an ID planted before login is useless (session fixation).
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $userId, 'password_stamp' => self::passwordStamp($passwordHash), 'since' => time()];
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

    /** A digest of the hash, so the session store never holds the hash itself. */
    private static function passwordStamp(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }

    public static function logOut(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function userId(): ?int
    {
        // A session from before this limit has no start time: it counts from now.
        if (isset($_SESSION['user_id']) && time() - ($_SESSION['since'] ??= time()) > self::MAX_SECONDS) {
            self::logOut();
        }
        return $_SESSION['user_id'] ?? null;
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    }
}
