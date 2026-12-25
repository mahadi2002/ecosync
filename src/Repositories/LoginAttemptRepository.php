<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

class LoginAttemptRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * What counts as one address. One home or phone has a whole IPv6 /64 and can use any address in it, so its last half
     * says nothing. An IPv4 address stays as it is, also when the server writes it the IPv6 way (::ffff:203.0.113.7).
     */
    public static function network(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }
        $bytes = (string) inet_pton($ip);
        return str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")
            ? (string) inet_ntop(substr($bytes, 12))
            : inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /** Returns the new ID. */
    public function add(string $emailHash, string $ip): int
    {
        $this->pdo->prepare('INSERT INTO login_attempts (email_hash, ip) VALUES (?, ?)')->execute([$emailHash, self::network($ip)]);
        return (int) $this->pdo->lastInsertId();
    }

    public function remove(int $id): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$id]);
    }

    /**
     * Attempts from this IP in the last $minutes, for one email or for all of them; $except leaves out
     * other kinds of row (the markers of sign-ups and recovery requests, which are not failed logins).
     *
     * @param list<string> $except
     * @return array{count: int, wait: int} wait = seconds until the oldest one expires
     */
    public function recent(string $ip, int $minutes, ?string $emailHash = null, array $except = []): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL ? MINUTE) AS wait
             FROM login_attempts
             WHERE ip = ? AND attempted_at > NOW() - INTERVAL ? MINUTE'
             . ($emailHash === null ? '' : ' AND email_hash = ?')
             . str_repeat(' AND email_hash <> ?', count($except))
        );
        $stmt->execute([$minutes, self::network($ip), $minutes, ...($emailHash === null ? [] : [$emailHash]), ...$except]);
        $row = $stmt->fetch();
        return ['count' => (int) $row['n'], 'wait' => (int) $row['wait']];
    }

    /**
     * The same for one account from every address.
     *
     * @return array{count: int, wait: int}
     */
    public function recentAnywhere(string $emailHash, int $minutes): array
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS n, TIMESTAMPDIFF(SECOND, NOW(), MIN(attempted_at) + INTERVAL ? MINUTE) AS wait
            FROM login_attempts WHERE email_hash = ? AND attempted_at > NOW() - INTERVAL ? MINUTE');
        $stmt->execute([$minutes, $emailHash, $minutes]);
        $row = $stmt->fetch();
        return ['count' => (int) $row['n'], 'wait' => (int) $row['wait']];
    }

    /** Forgets this email's attempts from this IP, and everybody's expired ones. */
    public function clear(string $emailHash, string $ip, int $minutes): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE email_hash = ? AND ip = ?')->execute([$emailHash, self::network($ip)]);
        $this->pdo->prepare('DELETE FROM login_attempts WHERE attempted_at <= NOW() - INTERVAL ? MINUTE')->execute([$minutes]);
    }
}
