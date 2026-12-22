<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

class LoginAttemptRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Returns the new ID. */
    public function add(string $emailHash, string $ip): int
    {
        $this->pdo->prepare('INSERT INTO login_attempts (email_hash, ip) VALUES (?, ?)')->execute([$emailHash, $ip]);
        return (int) $this->pdo->lastInsertId();
    }

    public function remove(int $id): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$id]);
    }

    /**
     * Attempts from this IP in the last $minutes, for one email or for all of them; $exceptHash
     * leaves out one kind of row (the sign-up marker, so sign-ups do not count as failed logins).
     *
     * @return array{count: int, wait: int} wait = seconds until the oldest one expires
     */
    public function recent(string $ip, int $minutes, ?string $emailHash = null, ?string $exceptHash = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL ? MINUTE) AS wait
             FROM login_attempts
             WHERE ip = ? AND attempted_at > NOW() - INTERVAL ? MINUTE'
             . ($emailHash === null ? '' : ' AND email_hash = ?')
             . ($exceptHash === null ? '' : ' AND email_hash <> ?')
        );
        $stmt->execute([$minutes, $ip, $minutes, ...($emailHash === null ? [] : [$emailHash]), ...($exceptHash === null ? [] : [$exceptHash])]);
        $row = $stmt->fetch();
        return ['count' => (int) $row['n'], 'wait' => (int) $row['wait']];
    }

    /** Forgets this email's attempts from this IP, and everybody's expired ones. */
    public function clear(string $emailHash, string $ip, int $minutes): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE email_hash = ? AND ip = ?')->execute([$emailHash, $ip]);
        $this->pdo->prepare('DELETE FROM login_attempts WHERE attempted_at <= NOW() - INTERVAL ? MINUTE')->execute([$minutes]);
    }
}
