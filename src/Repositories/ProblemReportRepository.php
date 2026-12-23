<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for "Report a problem" (CR-002, migration 022). */
class ProblemReportRepository
{
    private const COLUMNS = 'r.id, r.user_id, u.full_name AS user_name, u.email AS user_email, u.role AS user_role,
                             r.subject, r.message, r.status, r.reply, rb.full_name AS replied_by, r.owner_unread, r.created_at, r.updated_at';
    private const FROM = ' FROM problem_reports r JOIN users u ON u.id = r.user_id LEFT JOIN users rb ON rb.id = r.replied_by';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function create(int $userId, string $subject, string $message): int
    {
        $this->pdo->prepare('INSERT INTO problem_reports (user_id, subject, message) VALUES (?, ?, ?)')->execute([$userId, $subject, $message]);
        return (int) $this->pdo->lastInsertId();
    }

    public function countSince(int $userId, string $since): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM problem_reports WHERE user_id = ? AND created_at >= ?');
        $stmt->execute([$userId, $since]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . self::FROM . ' WHERE r.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::cast($row);
    }

    /** @return list<array<string, mixed>> one User's reports, newest first */
    public function byUser(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . self::FROM . ' WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 100');
        $stmt->execute([$userId]);
        return array_map(self::cast(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Newest first. $usersOnly: only reports from ordinary User accounts (what an Admin sees).
     *
     * @return list<array<string, mixed>>
     */
    public function list(?string $status, bool $usersOnly, int $limit = 200): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . self::FROM
            . " WHERE (? IS NULL OR r.status = ?) AND (? = 0 OR u.role = 'USER') ORDER BY r.id DESC LIMIT ?");
        $stmt->bindValue(1, $status, $status === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(2, $status, $status === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(3, (int) $usersOnly, PDO::PARAM_INT);
        $stmt->bindValue(4, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(self::cast(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function countOpen(bool $usersOnly): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM problem_reports r JOIN users u ON u.id = r.user_id
                                     WHERE r.status = 'OPEN' AND (? = 0 OR u.role = 'USER')");
        $stmt->execute([(int) $usersOnly]);
        return (int) $stmt->fetchColumn();
    }

    /** False when nothing changed (the same status again). */
    public function setStatus(int $id, string $status): bool
    {
        $stmt = $this->pdo->prepare('UPDATE problem_reports SET status = ?, owner_unread = 1, updated_at = NOW() WHERE id = ? AND status <> ?');
        $stmt->execute([$status, $id, $status]);
        return $stmt->rowCount() === 1;
    }

    public function setReply(int $id, string $reply, int $by): void
    {
        $this->pdo->prepare('UPDATE problem_reports SET reply = ?, replied_by = ?, owner_unread = 1, updated_at = NOW() WHERE id = ?')->execute([$reply, $by, $id]);
    }

    /** How many of the User's reports were answered since they last looked. */
    public function countUnread(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM problem_reports WHERE user_id = ? AND owner_unread = 1');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function markRead(int $userId): void
    {
        $this->pdo->prepare('UPDATE problem_reports SET owner_unread = 0 WHERE user_id = ? AND owner_unread = 1')->execute([$userId]);
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function cast(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'user_id' => (int) $r['user_id'],
            'user_name' => (string) $r['user_name'],
            'user_email' => (string) $r['user_email'],
            'user_role' => (string) $r['user_role'],
            'subject' => (string) $r['subject'],
            'message' => (string) $r['message'],
            'status' => (string) $r['status'],
            'reply' => $r['reply'] === null ? null : (string) $r['reply'],
            'replied_by' => $r['replied_by'] === null ? null : (string) $r['replied_by'],
            'unread' => (bool) $r['owner_unread'],
            'created_at' => (string) $r['created_at'],
            'updated_at' => $r['updated_at'] === null ? null : (string) $r['updated_at'],
        ];
    }
}
