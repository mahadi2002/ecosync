<?php
declare(strict_types=1);

namespace App\Http;

/** Every API answer is {ok: true, data} or {ok: false, error}. */
final class Response
{
    /** @param string $cacheControl the default stops caching; only public, non-personal answers should change it */
    public static function ok(mixed $data = null, string $cacheControl = 'no-store'): never
    {
        self::send(200, ['ok' => true, 'data' => $data], $cacheControl);
    }

    public static function created(mixed $data = null): never
    {
        self::send(201, ['ok' => true, 'data' => $data]);
    }

    public static function error(int $status, string $message): never
    {
        self::send($status, ['ok' => false, 'error' => $message]);
    }

    /** @param array<string, mixed> $body */
    private static function send(int $status, array $body, string $cacheControl = 'no-store'): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: ' . $cacheControl);
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        exit;
    }
}
