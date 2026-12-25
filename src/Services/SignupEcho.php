<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use PDO;
use Throwable;

/**
 * SEC-11: signing up with an address that already has an account changes nothing, so signing in right after used to answer
 * "wrong password" where a new account answers "waiting for approval", and told a stranger who has one. This remembers
 * such a sign-up for a week, so that the sign-in gives the same answer. Only a keyed digest is kept: no address, no name
 * and no password, and without var/app.key nobody can test a guess against it.
 */
final class SignupEcho
{
    private const DAYS = 7;

    public function __construct(private readonly PDO $pdo, private readonly AppKey $key)
    {
    }

    public static function create(PDO $pdo): self
    {
        return new self($pdo, AppKey::create());
    }

    /** Never fails the sign-up: an error here would itself tell the two apart. */
    public function remember(string $email, string $password): void
    {
        try {
            $this->pdo->exec('DELETE FROM signup_echoes WHERE created_at < NOW() - INTERVAL ' . self::DAYS . ' DAY');
            $add = $this->pdo->prepare('INSERT INTO signup_echoes (digest) VALUES (?) ON DUPLICATE KEY UPDATE created_at = NOW()');
            // A new account could sign in by its user name too: the one it would have got.
            foreach (array_filter([$email, AccountService::suggestUsername($email, new UserRepository($this->pdo), $email)]) as $login) {
                $add->execute([$this->digest($login, $password)]);
            }
        } catch (Throwable $e) {
            error_log('EcoSync: sign-up echo not kept: ' . $e->getMessage());
        }
    }

    /** Whether somebody signed up with these two in the last days and was told that the account waits for approval. */
    public function answers(string $login, string $password): bool
    {
        try {
            $find = $this->pdo->prepare('SELECT 1 FROM signup_echoes WHERE digest = ? AND created_at >= NOW() - INTERVAL ' . self::DAYS . ' DAY');
            $find->execute([$this->digest($login, $password)]);
            return $find->fetchColumn() !== false;
        } catch (Throwable $e) {
            error_log('EcoSync: sign-up echo not read: ' . $e->getMessage());
            return false;
        }
    }

    private function digest(string $login, string $password): string
    {
        return $this->key->digest(strtolower(trim($login)) . "\0" . $password, 'signup-echo');
    }
}
