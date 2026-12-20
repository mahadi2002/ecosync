<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Read-only queries behind GET /api/activity.php (FR-15). */
class ActivityRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Newest state changes first. Uses the primary key of device_state_log, so
     * "id > since" is an index range scan and LIMIT keeps it bounded.
     * Only the user's display name is selected, never email or password_hash.
     *
     * @return list<array<string, mixed>>
     */
    public function stateChangesAfter(int $afterId, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.from_state, l.to_state, l.source, l.sim_time, l.created_at, l.reason,
                    d.name AS device_name, u.full_name AS user_name, r.name AS rule_name
             FROM device_state_log l
             JOIN devices d ON d.id = l.device_id
             LEFT JOIN users u ON u.id = l.user_id
             LEFT JOIN rules r ON r.id = l.rule_id
             WHERE l.id > :after
             ORDER BY l.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':after', $afterId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
