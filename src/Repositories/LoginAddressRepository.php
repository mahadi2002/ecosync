<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The internet addresses each account signed in from in the last 90 days (X4): the sign-in limit treats them as the owner's. */
final class LoginAddressRepository
{
    private const DAYS = 90;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function knows(int $userId, string $ip): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM login_addresses WHERE user_id = ? AND ip = ? AND seen_at > NOW() - INTERVAL ? DAY');
        $stmt->execute([$userId, self::network($ip), self::DAYS]);
        return $stmt->fetchColumn() !== false;
    }

    /** Call after a complete sign-in, never after a wrong password. */
    public function remember(int $userId, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO login_addresses (user_id, ip, seen_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE seen_at = NOW()')
            ->execute([$userId, self::network($ip)]);
        $this->pdo->prepare('DELETE FROM login_addresses WHERE seen_at < NOW() - INTERVAL ? DAY')->execute([self::DAYS]);
    }

    /** One home has a whole IPv6 /64, and its devices change their address in it every day. */
    private static function network(string $ip): string
    {
        $bytes = inet_pton($ip);
        return $bytes !== false && strlen($bytes) === 16 ? inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8)) . '/64' : $ip;
    }
}
