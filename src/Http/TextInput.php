<?php
declare(strict_types=1);

namespace App\Http;

use App\Exceptions\ValidationException;

/**
 * A text field from a request (SCRUM-107). A list or an object where text belongs is a 400 with
 * a clear message, not a PHP "Array to string conversion" and a 500. Numbers are taken as text
 * (a floor of 9 is "9").
 */
final class TextInput
{
    /** @param array<array-key, mixed> $input */
    public static function get(array $input, string $key, string $default = ''): string
    {
        $value = $input[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        throw new ValidationException("$key must be text");
    }
}
