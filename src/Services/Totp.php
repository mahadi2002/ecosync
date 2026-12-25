<?php
declare(strict_types=1);

namespace App\Services;

/** The six-digit codes of an authenticator app: RFC 6238 with its usual settings (HMAC-SHA1, a new code every 30 seconds). */
final class Totp
{
    private const SECONDS = 30;
    /** One step early or late: the phone's clock may be a little off, and typing takes a moment. */
    private const DRIFT = 1;
    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** $length random letters and digits (A-Z, 2-7), 5 bits each: 32 make the 160-bit key that RFC 4226 asks for. */
    public static function randomText(int $length = 32): string
    {
        $text = '';
        for ($i = 0; $i < $length; $i++) {
            $text .= self::BASE32[random_int(0, 31)];
        }
        return $text;
    }

    public static function code(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::bytes($key), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = unpack('N', substr($hash, $offset, 4));
        return str_pad((string) ((($number[1] ?? 0) & 0x7FFFFFFF) % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** The time step this code belongs to, or null when it is wrong, too old, or not newer than the last one used. */
    public static function step(string $key, string $code, int $now, int $lastUsed = 0): ?int
    {
        $current = intdiv($now, self::SECONDS);
        $found = null;
        for ($step = $current - self::DRIFT; $step <= $current + self::DRIFT; $step++) {
            if (hash_equals(self::code($key, $step), $code) && $step > $lastUsed) {
                $found = $step;
            }
        }
        return $found;
    }

    /** What an authenticator app reads from the QR code, or opens on the phone itself. */
    public static function link(string $key, string $email): string
    {
        return 'otpauth://totp/EcoSync:' . rawurlencode($email) . "?secret=$key&issuer=EcoSync";
    }

    private static function bytes(string $key): string
    {
        $bits = '';
        foreach (str_split($key) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $letter)), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8) as $byte) {
            $bytes .= chr((int) bindec($byte));
        }
        return $bytes;
    }
}
