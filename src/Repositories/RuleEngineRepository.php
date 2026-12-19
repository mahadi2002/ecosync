<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** What the RuleEngine reads: the rules, the devices and how long a zone has been empty (FR-10). */
class RuleEngineRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Enabled rules, first to be applied first (priority 1 beats priority 2).
     *
     * @return list<array{id: int, name: string, condition_key: string, action_key: string, priority: int, grace_minutes: int}>
     */
    public function enabledRules(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, name, condition_key, action_key, priority, grace_minutes
             FROM rules WHERE enabled = 1 ORDER BY priority, id'
        )->fetchAll();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'condition_key' => (string) $r['condition_key'],
            'action_key' => (string) $r['action_key'],
            'priority' => (int) $r['priority'],
            'grace_minutes' => (int) $r['grace_minutes'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function devices(): array
    {
        return $this->pdo->query(
            'SELECT id, zone_id, name, category, setpoint_c, safety_critical, state, override_until
             FROM devices ORDER BY id'
        )->fetchAll();
    }

    /** @return list<int> */
    public function zoneIds(): array
    {
        return array_map('intval', $this->pdo->query('SELECT id FROM zones ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Since when the zone has been empty at $simTime, or null when it is occupied or has no
     * occupancy rows yet. The latest row at or before $simTime decides; the empty spell
     * starts at the first "empty" row after the last "occupied" row.
     */
    public function emptySince(int $zoneId, string $simTime): ?string
    {
        $latest = $this->pdo->prepare(
            'SELECT occupied FROM occupancy_log WHERE zone_id = ? AND sim_time <= ?
             ORDER BY sim_time DESC, id DESC LIMIT 1'
        );
        $latest->execute([$zoneId, $simTime]);
        $row = $latest->fetch();
        if ($row === false || (int) $row['occupied'] !== 0) {
            return null;
        }
        $since = $this->pdo->prepare(
            'SELECT MIN(sim_time) FROM occupancy_log
             WHERE zone_id = ? AND occupied = 0 AND sim_time <= ?
               AND sim_time > COALESCE((SELECT MAX(sim_time) FROM occupancy_log
                                        WHERE zone_id = ? AND occupied = 1 AND sim_time <= ?), \'1000-01-01\')'
        );
        $since->execute([$zoneId, $simTime, $zoneId, $simTime]);
        $value = $since->fetchColumn();
        return $value === false || $value === null ? null : (string) $value;
    }
}
