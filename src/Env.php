<?php
declare(strict_types=1);

namespace App;

/**
 * Reads KEY=value lines from .env. A key keeps the first value loaded, so a file loaded earlier
 * (the HTTP-level tests point the app at the test database this way) is not overridden by .env.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            self::$values[trim($key)] ??= trim(trim($value), "\"'");
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        return self::$values[$key] ?? $default;
    }
}
