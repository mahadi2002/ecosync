<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Models\User;
use App\Services\SpaceScope;
use PDO;

/** The UIU building's rules (site_id NULL). Every other place's are in PlaceRuleRepository. */
final class RuleRepository
{
    private const COLUMNS = 'id, name, condition_key, action_key, priority, grace_minutes, enabled, created_by, created_at, updated_at';

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /** CR-002: the Spaces $user may see, read from this repository's database (isOperator() for rule changes). */
    public function scopeFor(User $user): SpaceScope
    {
        return SpaceScope::of($user, $this->pdo);
    }

    /** @return list<array<string, mixed>> */
    public function findAll(): array
    {
        $rows = $this->pdo->query('SELECT ' . self::COLUMNS . ' FROM rules WHERE site_id IS NULL ORDER BY priority ASC, id ASC')
            ->fetchAll(PDO::FETCH_ASSOC);

        return array_map([$this, 'cast'], $rows);
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rules WHERE site_id IS NULL AND id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->cast($row);
    }

    /** @return array<string, mixed>|null */
    public function findByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM rules WHERE site_id IS NULL AND name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->cast($row);
    }

    public function create(string $name, string $conditionKey, string $actionKey, int $priority, int $grace, bool $enabled, int $createdBy): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rules (name, condition_key, action_key, priority, grace_minutes, enabled, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $conditionKey, $actionKey, $priority, $grace, (int) $enabled, $createdBy]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, string $conditionKey, string $actionKey, int $priority, int $grace, bool $enabled): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE rules SET name = ?, condition_key = ?, action_key = ?, priority = ?, grace_minutes = ?, enabled = ?
             WHERE id = ?'
        );
        $stmt->execute([$name, $conditionKey, $actionKey, $priority, $grace, (int) $enabled, $id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function cast(array $row): array
    {
        foreach (['id', 'priority', 'grace_minutes'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        $row['created_by'] = $row['created_by'] === null ? null : (int) $row['created_by'];
        $row['enabled'] = (bool) $row['enabled'];

        return $row;
    }
}
