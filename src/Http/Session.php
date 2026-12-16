<?php
declare(strict_types=1);

namespace App\Http;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('ecosync_session');
        session_start([
            'use_strict_mode' => true,          // refuse session IDs the server did not create
            'use_only_cookies' => true,
            'cookie_httponly' => true,          // page JS cannot read the cookie
            'cookie_samesite' => 'Lax',
            'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
        ]);
    }

    public static function logIn(int $userId): void
    {
        // New ID at login, so an ID planted before login is useless (session fixation).
        session_regenerate_id(true);
        $_SESSION = ['user_id' => $userId];
    }

    public static function logOut(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function userId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    }
}
