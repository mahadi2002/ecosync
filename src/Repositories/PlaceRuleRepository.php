<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** The rules of every place but the UIU building (rules.site_id), and the list the Admins suggest (suggested_rules). */
final class PlaceRuleRepository
{
    private const COLUMNS = 'r.id, r.site_id, r.suggested_id, r.name, r.condition_key, r.action_key, r.priority, r.grace_minutes, r.enabled, r.zone_id, r.target_category, r.target_device_id, r.from_time, r.to_time';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array{id: int, name: string, rules_on: bool}> the owner's places, without the UIU building and rooms set aside */
    public function places(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, auto_rules FROM sites WHERE created_by = ? AND parked_for IS NULL AND id <> ' . SiteRepository::DEFAULT_SITE_SQL . ' ORDER BY id');
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'rules_on' => (int) $r['auto_rules'] === 1], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array<string, mixed>> in the order they run */
    public function ofPlace(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rules r WHERE r.site_id = ? ORDER BY r.priority, r.id');
        $stmt->execute([$siteId]);
        return array_map(self::rule(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<string, mixed>|null a rule in one of the owner's places */
    public function find(int $id, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rules r JOIN sites s ON s.id = r.site_id WHERE r.id = ? AND s.created_by = ? AND s.parked_for IS NULL');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::rule($row) : null;
    }

    /** @return list<array{id: int, name: string}> */
    public function rooms(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM zones WHERE site_id = ? ORDER BY name');
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{id: int, name: string, category: string, zone_id: int, safety_critical: bool}> */
    public function devices(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT d.id, d.name, d.category, d.zone_id, d.safety_critical FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? ORDER BY z.name, d.name');
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'category' => (string) $r['category'],
            'zone_id' => (int) $r['zone_id'], 'safety_critical' => (int) $r['safety_critical'] === 1], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string, mixed> $v the columns of save() */
    public function add(int $siteId, int $userId, ?int $suggestedId, array $v): int
    {
        $this->pdo->prepare(
            'INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, zone_id, target_category, target_device_id, from_time, to_time, site_id, name_scope, suggested_id, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([...self::values($v), $siteId, $siteId, $suggestedId, $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $v */
    public function save(int $id, array $v): void
    {
        $this->pdo->prepare(
            'UPDATE rules SET name = ?, condition_key = ?, action_key = ?, priority = ?, grace_minutes = ?, enabled = ?, zone_id = ?, target_category = ?, target_device_id = ?, from_time = ?, to_time = ? WHERE id = ?'
        )->execute([...self::values($v), $id]);
    }

    public function remove(int $id): void
    {
        $this->pdo->prepare('DELETE FROM rules WHERE id = ? AND site_id IS NOT NULL')->execute([$id]);
    }

    public function letRun(int $siteId): void
    {
        $this->pdo->prepare('UPDATE sites SET auto_rules = 1 WHERE id = ?')->execute([$siteId]);
    }

    /** @return list<array<string, mixed>> */
    public function suggestions(bool $onlyOffered = true): array
    {
        return array_map(self::suggestion(...), $this->pdo->query(
            'SELECT id, name, condition_key, action_key, priority, grace_minutes, offered FROM suggested_rules' . ($onlyOffered ? ' WHERE offered = 1' : '') . ' ORDER BY priority, id'
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array{name: string, condition_key: string, action_key: string, priority: int, grace_minutes: int, enabled: bool} $v */
    public function saveSuggestion(?int $id, array $v): int
    {
        $values = [$v['name'], $v['condition_key'], $v['action_key'], $v['priority'], $v['grace_minutes'], (int) $v['enabled']];
        if ($id !== null) {
            $this->pdo->prepare('UPDATE suggested_rules SET name = ?, condition_key = ?, action_key = ?, priority = ?, grace_minutes = ?, offered = ? WHERE id = ?')->execute([...$values, $id]);
            return $id;
        }
        $this->pdo->prepare('INSERT INTO suggested_rules (name, condition_key, action_key, priority, grace_minutes, offered) VALUES (?, ?, ?, ?, ?, ?)')->execute($values);
        return (int) $this->pdo->lastInsertId();
    }

    public function removeSuggestion(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM suggested_rules WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * @param array<string, mixed> $v
     * @return list<mixed>
     */
    private static function values(array $v): array
    {
        return [$v['name'], $v['condition_key'], $v['action_key'], $v['priority'], $v['grace_minutes'], (int) $v['enabled'],
            $v['zone_id'] ?? null, $v['target_category'] ?? null, $v['target_device_id'] ?? null, $v['from_time'] ?? null, $v['to_time'] ?? null];
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function rule(array $r): array
    {
        foreach (['id', 'site_id', 'suggested_id', 'priority', 'grace_minutes', 'zone_id', 'target_device_id'] as $key) {
            $r[$key] = $r[$key] === null ? null : (int) $r[$key];
        }
        foreach (['from_time', 'to_time'] as $key) {
            $r[$key] = $r[$key] === null ? null : substr((string) $r[$key], 0, 5);
        }
        $r['enabled'] = (int) $r['enabled'] === 1;
        return $r;
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function suggestion(array $r): array
    {
        return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'condition_key' => (string) $r['condition_key'], 'action_key' => (string) $r['action_key'],
            'priority' => (int) $r['priority'], 'grace_minutes' => (int) $r['grace_minutes'], 'offered' => (int) $r['offered'] === 1];
    }
}
