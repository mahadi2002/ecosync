<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ConflictException;
use App\Exceptions\ValidationException;

/**
 * S-9: two pages may have the same edit form open. A form sends the values it was opened with (opened_with), and the
 * save is refused when the row no longer has them, so the last save never silently undoes the one before it.
 * Without opened_with nothing is checked: scripts and older pages go on working.
 */
final class OpenedWith
{
    /**
     * @param array<string, mixed> $input the request body
     * @param array<string, mixed> $current the row as it is now
     * @param list<string> $fields the fields the form edits
     */
    public static function check(array $input, array $current, array $fields, string $what): void
    {
        $opened = $input['opened_with'] ?? null;
        if ($opened === null) {
            return;
        }
        if (!is_array($opened)) {
            throw new ValidationException('opened_with must hold the values the form was opened with.');
        }
        foreach ($fields as $field) {
            if (!array_key_exists($field, $opened)) {
                continue;
            }
            $was = $opened[$field];
            if ($was !== null && !is_scalar($was)) {
                throw new ValidationException("opened_with.$field must be a plain value.");
            }
            $now = $current[$field] ?? null;
            if (self::text($was) !== self::text(is_scalar($now) ? $now : null)) {
                throw new ConflictException("This $what was changed on another page after you opened it. Nothing was saved.");
            }
        }
    }

    /** true and 1, 3 and "3", null and "" are the same value to a form. */
    private static function text(string|int|float|bool|null $value): string
    {
        return is_bool($value) ? (string) (int) $value : trim((string) $value);
    }
}
