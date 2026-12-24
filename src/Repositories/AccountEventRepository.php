<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The audit trail of account managers' actions (CR-002, migration 023): who did what to whom, and when. */
class AccountEventRepository
{
    public const ACTIONS = ['APPROVE', 'DEACTIVATE', 'REACTIVATE', 'PROMOTE_ADMIN', 'DEMOTE_ADMIN', 'REPORT_RESOLVE', 'REPORT_REOPEN', 'REPORT_REPLY', 'RESET_LINK', 'DELETE',
        'REJECT', 'ANNOUNCE', 'ANNOUNCE_REMOVE', 'SELF_CLOSE', 'SELF_DELETE', 'RENAME', 'CODE_ON', 'CODE_OFF', 'CODE_RESET'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @param ?string $detail what the names do not say, at most 500 characters: never a password, link or code */
    public function record(?int $actorId, ?int $targetId, string $action, ?int $reportId = null, ?string $targetName = null, ?string $detail = null): void
    {
        $this->pdo->prepare('INSERT INTO account_events (actor_user_id, target_user_id, target_name, action, report_id, detail) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$actorId, $targetId, $targetName, $action, $reportId, $detail]);
    }

    /**
     * Newest first, with the names of who acted and on whom (names only, never anything from a Space).
     *
     * @return list<array{id: int, action: string, created_at: string, actor: ?string, target: ?string, target_email: ?string, report_id: ?int, detail: ?string}>
     */
    public function recent(int $limit, ?int $actorId = null, ?int $targetId = null): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.id, e.action, e.created_at, e.report_id, e.detail, COALESCE(a.full_name, e.actor_name) AS actor, a.email AS actor_email, COALESCE(t.full_name, e.target_name) AS target, t.email AS target_email
             FROM account_events e
             LEFT JOIN users a ON a.id = e.actor_user_id
             LEFT JOIN users t ON t.id = e.target_user_id
             WHERE (? IS NULL OR e.actor_user_id = ?) AND (? IS NULL OR e.target_user_id = ?)
             ORDER BY e.id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $actorId, $actorId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(2, $actorId, $actorId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(3, $targetId, $targetId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(4, $targetId, $targetId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(5, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'action' => (string) $r['action'],
            'created_at' => (string) $r['created_at'],
            'actor' => $r['actor'] === null ? null : (string) $r['actor'],
            'actor_email' => $r['actor_email'] === null ? null : (string) $r['actor_email'],
            'target' => $r['target'] === null ? null : (string) $r['target'],
            'target_email' => $r['target_email'] === null ? null : (string) $r['target_email'],
            'report_id' => $r['report_id'] === null ? null : (int) $r['report_id'],
            'detail' => $r['detail'] === null ? null : (string) $r['detail'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<string, int> action => how often this manager did it */
    public function countsBy(int $actorId): array
    {
        $stmt = $this->pdo->prepare('SELECT action, COUNT(*) FROM account_events WHERE actor_user_id = ? GROUP BY action');
        $stmt->execute([$actorId]);
        return array_map(intval(...), $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
