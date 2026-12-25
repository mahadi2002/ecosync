<?php
declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;

/**
 * The code of a place's caretakers (a mosque's imam, muezzin or khadem, a guard): who has it updates the rooms by QR code
 * without an account. A phone that entered it keeps a pass in a cookie. The pass is a keyed digest over the stored hash,
 * so it cannot be made without the server's key, and a new code ends the passes of every phone at once.
 */
final class CaretakerPass
{
    /** Half a year: a caretaker's phone is asked again only now and then. */
    public const SECONDS = 15552000;

    private const WEAK = ['123456', '654321', '012345', '543210'];

    public function __construct(private readonly AppKey $key)
    {
    }

    /** What the owner typed, as it is stored. */
    public static function hash(mixed $code): string
    {
        $code = is_string($code) ? trim($code) : '';
        if (preg_match('/^[0-9]{6}$/', $code) !== 1) {
            throw new ValidationException('The caretaker code has 6 digits.');
        }
        if (in_array($code, self::WEAK, true) || count(array_unique(str_split($code))) < 3) {
            throw new ValidationException('This code is easy to guess. Choose another one.');
        }
        return password_hash($code, PASSWORD_DEFAULT);
    }

    /** The cookie's name; it does not give the place's id away. */
    public function name(int $siteId): string
    {
        return 'ecosync_caretaker_' . substr($this->key->digest((string) $siteId, 'caretaker-name'), 0, 16);
    }

    public function value(int $siteId, string $hash): string
    {
        return $this->key->digest("$siteId|$hash", 'caretaker-pass');
    }

    /** @param array<mixed> $cookies */
    public function has(array $cookies, int $siteId, string $hash): bool
    {
        $sent = $cookies[$this->name($siteId)] ?? null;
        return is_string($sent) && hash_equals($this->value($siteId, $hash), $sent);
    }
}
