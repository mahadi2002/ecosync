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

    /** A digest nobody can compute or test a guess against without the key file. $for keeps the uses apart. */
    public function digest(string $text, string $for): string
    {
        return hash_hmac('sha256', $for . "\0" . $text, $this->key(true) ?? throw new RuntimeException('no key'));
    }

    private function key(bool $make): ?string
    {
        if ($make && !is_file($this->file)) {
            if (!is_dir(dirname($this->file))) {
                @mkdir(dirname($this->file), 0700, true);
            }
            $this->make();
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

    /** Two requests may need the first key at once: the lock lets one write it, and the other then finds it there. */
    private function make(): void
    {
        $lock = @fopen($this->file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException("Cannot write {$this->file}");
        }
        try {
            clearstatcache();
            if (is_file($this->file)) {
                return;
            }
            // Written whole under another name first, so nobody ever reads half a key.
            $draft = $this->file . '.new';
            if (@file_put_contents($draft, random_bytes(32)) !== 32 || !(@chmod($draft, 0600) && @rename($draft, $this->file))) {
                throw new RuntimeException("Cannot write {$this->file}");
            }
        } finally {
            fclose($lock);
        }
    }
}
