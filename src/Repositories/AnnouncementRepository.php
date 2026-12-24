<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for announcements (migrations 028 and 034): written by account managers, shown to their audience until they end. */
class AnnouncementRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(string $message, int $by, int $days, string $audience): int
    {
        $this->pdo->prepare('INSERT INTO announcements (message, created_by, ends_at, audience) VALUES (?, ?, NOW() + INTERVAL ? DAY, ?)')
            ->execute([$message, $by, $days, $audience]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array{id: int, message: string, audience: string, created_by: ?int, author: ?string, created_at: string, ends_at: string}> not ended yet, newest first */
    public function active(int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT n.id, n.message, n.audience, n.created_by, u.full_name AS author, n.created_at, n.ends_at
             FROM announcements n LEFT JOIN users u ON u.id = n.created_by
             WHERE n.ends_at > NOW() ORDER BY n.id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'message' => (string) $r['message'],
            'audience' => (string) $r['audience'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
            'author' => $r['author'] === null ? null : (string) $r['author'],
            'created_at' => (string) $r['created_at'],
            'ends_at' => (string) $r['ends_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$id]);
    }

    public function seenId(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT announcement_seen_id FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** Never goes back, so an old tab cannot make a newer announcement new again. */
    public function markSeen(int $userId, int $upToId): void
    {
        $this->pdo->prepare('UPDATE users SET announcement_seen_id = GREATEST(announcement_seen_id, ?) WHERE id = ?')->execute([$upToId, $userId]);
    }
}
