<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Encrypts what the database keeps but must not show to whoever reads a copy of it: the authenticator keys. The app's
 * own key is a file of random bytes outside the web root, made when it is first needed. It is not derived from .env:
 * the only secret there is the database password, which may be empty and changes, and then every code would stop.
 */
final class AppKey
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $file)
    {
    }

    public static function create(): self
    {
        return new self(dirname(__DIR__, 2) . '/var/app.key');
    }

    /** $for names whose text this is; it opens for nobody else. */
    public function seal(string $text, string $for): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $sealed = openssl_encrypt($text, self::CIPHER, $this->key(true) ?? throw new RuntimeException('no key'), OPENSSL_RAW_DATA, $iv, $tag, $for);
        return base64_encode($iv . $tag . $sealed);
    }

    /** Null when the text was changed, belongs to somebody else, or the key file is gone. */
    public function open(string $sealed, string $for): ?string
    {
        $raw = (string) base64_decode($sealed, true);
        $key = $this->key(false);
        if ($key === null || strlen($raw) < 29) {
            return null;
        }
        $text = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $for);
        return $text === false ? null : $text;
    }

    private function key(bool $make): ?string
    {
        if ($make && !is_file($this->file)) {
            if (!is_dir(dirname($this->file))) {
                @mkdir(dirname($this->file), 0700, true);
            }
            // Written whole under another name first; link() fails if another request made the key meanwhile, so one key wins.
            $draft = $this->file . '.' . bin2hex(random_bytes(6));
            if (@file_put_contents($draft, random_bytes(32)) !== 32) {
                throw new RuntimeException("Cannot write {$this->file}");
            }
            @chmod($draft, 0600);
            if (!@link($draft, $this->file) && !is_file($this->file)) {
                @rename($draft, $this->file); // a disk without hard links
            }
            @unlink($draft);
        }
        $key = is_file($this->file) ? (string) file_get_contents($this->file) : '';
        if (strlen($key) !== 32) {
            if ($make) {
                throw new RuntimeException("{$this->file} is not a key");
            }
            return null;
        }
        return $key;
    }
}
