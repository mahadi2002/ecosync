<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** One-time links for account recovery (CR-006). Only the SHA-256 of a token is stored. A NOTICE is an email without a link. */
class AccountTokenRepository
{
    public const RESET = 'RESET';
    public const VERIFY = 'VERIFY';
    public const NOTICE = 'NOTICE';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function add(int $userId, string $purpose, string $email, string $token, int $minutes): void
    {
        $this->pdo->exec('DELETE FROM account_tokens WHERE created_at < NOW() - INTERVAL 7 DAY');
        $this->pdo->prepare(
            'INSERT INTO account_tokens (user_id, purpose, email, token_hash, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ? MINUTE)'
        )->execute([$userId, $purpose, $email, hash('sha256', $token), $minutes]);
    }

    /** Links of this kind made for the account in the last hour. */
    public function recentCount(int $userId, string $purpose): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM account_tokens WHERE user_id = ? AND purpose = ? AND created_at > NOW() - INTERVAL 1 HOUR');
        $stmt->execute([$userId, $purpose]);
        return (int) $stmt->fetchColumn();
    }

    /** The mail server refused the link, so nobody has it and it does not count towards the hourly limit. */
    public function drop(string $token): void
    {
        $this->pdo->prepare('DELETE FROM account_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }

    /**
     * Uses the link up. The UPDATE decides, so two requests at once cannot both use it.
     *
     * @return array{user_id: int, email: string}|null null if it is unknown, used or expired
     */
    public function take(string $token, string $purpose): ?array
    {
        $hash = hash('sha256', $token);
        $stmt = $this->pdo->prepare('UPDATE account_tokens SET used_at = NOW() WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([$hash, $purpose]);
        if ($stmt->rowCount() !== 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT user_id, email FROM account_tokens WHERE token_hash = ?');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        return ['user_id' => (int) $row['user_id'], 'email' => (string) $row['email']];
    }

    /** Whether the link still works. take() decides; this only tells the page what to say. */
    public function isOpen(string $token, string $purpose): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM account_tokens WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute([hash('sha256', $token), $purpose]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array{user_id: int, email: string}|null whose link this is, used or not; null if it is unknown */
    public function owner(string $token, string $purpose): ?array
    {
        $stmt = $this->pdo->prepare('SELECT user_id, email FROM account_tokens WHERE token_hash = ? AND purpose = ?');
        $stmt->execute([hash('sha256', $token), $purpose]);
        $row = $stmt->fetch();
        return $row === false ? null : ['user_id' => (int) $row['user_id'], 'email' => (string) $row['email']];
    }

    /** Every open link of the account stops working. */
    public function revokeAll(int $userId): void
    {
        $this->pdo->prepare('UPDATE account_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
    }
}
