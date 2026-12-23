<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Models\User;
use App\Services\SpaceScope;
use App\Exceptions\ConflictException;
use PDO;
use PDOException;

/** SQL for sites, floors and units, the places above zones (SCRUM-110). */
final class SiteRepository
{
    /**
     * The default site: the first one (lowest id). seed.sql and migration 012 both make
     * "UIU campus" first, and the scenario files name its zones and devices. A fixed SQL
     * fragment with no input in it, so it is safe to place inside a query.
     */
    public const DEFAULT_SITE_SQL = '(SELECT MIN(id) FROM sites)';

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /** CR-002: the Spaces $user may see, read from this repository's database. */
    public function scopeFor(User $user): SpaceScope
    {
        return SpaceScope::of($user, $this->pdo);
    }

    public function defaultSiteId(): ?int
    {
        $id = $this->pdo->query('SELECT ' . self::DEFAULT_SITE_SQL)->fetchColumn();
        return $id === null || $id === false ? null : (int) $id;
    }

    /** @return list<array{id: int, name: string, type: string, type_label: ?string, created_by: ?int, created_at: string}> */
    public function sites(): array
    {
        $rows = $this->pdo->query('SELECT id, name, type, type_label, created_by, created_at FROM sites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        return array_map([self::class, 'castSite'], $rows);
    }

    /** @return list<array{id: int, site_id: int, label: string, sort_order: int}> */
    public function floors(): array
    {
        $rows = $this->pdo->query('SELECT id, site_id, label, sort_order FROM floors ORDER BY site_id, sort_order, label, id')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_map([self::class, 'castFloor'], $rows);
    }

    /** @return list<array{id: int, floor_id: int, site_id: int, name: string, type: string, zone_count: int}> */
    public function units(): array
    {
        $rows = $this->pdo->query(
            'SELECT u.id, u.floor_id, u.site_id, u.name, u.type,
                    (SELECT COUNT(*) FROM zones z WHERE z.unit_id = u.id) AS zone_count
             FROM units u ORDER BY u.floor_id, u.name, u.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map([self::class, 'castUnit'], $rows);
    }

    /** @return array{id: int, name: string, type: string, type_label: ?string, created_by: ?int, created_at: string}|null */
    public function findSite(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, type, type_label, created_by, created_at FROM sites WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::castSite($row);
    }

    /** @return array{id: int, site_id: int, label: string, sort_order: int}|null */
    public function findFloor(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, site_id, label, sort_order FROM floors WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::castFloor($row);
    }

    /** @return array{id: int, floor_id: int, site_id: int, name: string, type: string, zone_count: int}|null */
    public function findUnit(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.floor_id, u.site_id, u.name, u.type,
                    (SELECT COUNT(*) FROM zones z WHERE z.unit_id = u.id) AS zone_count
             FROM units u WHERE u.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : self::castUnit($row);
    }

    public function createSite(string $name, string $type, ?int $createdBy, ?string $typeLabel = null): int
    {
        $this->run('INSERT INTO sites (name, type, type_label, created_by) VALUES (?, ?, ?, ?)', [$name, $type, $typeLabel, $createdBy], 'The site could not be saved.');
        return (int) $this->pdo->lastInsertId();
    }

    public function updateSite(int $id, string $name, string $type, ?string $typeLabel = null): void
    {
        $this->run('UPDATE sites SET name = ?, type = ?, type_label = ? WHERE id = ?', [$name, $type, $typeLabel, $id], 'The site could not be saved.');
    }

    public function deleteSite(int $id): void
    {
        $this->run('DELETE FROM sites WHERE id = ?', [$id], 'The site still has floors or rooms, so it cannot be deleted.');
    }

    /** How many sites the user created; none means the set-up wizard opens after login (SCRUM-112). */
    public function countSitesCreatedBy(int $userId): int
    {
        return $this->count('SELECT COUNT(*) FROM sites WHERE created_by = ? AND parked_for IS NULL', $userId);
    }

    public function countFloors(int $siteId): int
    {
        return $this->count('SELECT COUNT(*) FROM floors WHERE site_id = ?', $siteId);
    }

    public function countZonesInSite(int $siteId): int
    {
        return $this->count('SELECT COUNT(*) FROM zones WHERE site_id = ?', $siteId);
    }

    public function countUnits(int $floorId): int
    {
        return $this->count('SELECT COUNT(*) FROM units WHERE floor_id = ?', $floorId);
    }

    public function floorLabelTaken(int $siteId, string $label, ?int $exceptId = null): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM floors WHERE site_id = ? AND label = ?');
        $stmt->execute([$siteId, $label]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    public function unitNameTaken(int $floorId, string $name, ?int $exceptId = null): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM units WHERE floor_id = ? AND name = ?');
        $stmt->execute([$floorId, $name]);
        $id = $stmt->fetchColumn();
        return $id !== false && (int) $id !== $exceptId;
    }

    /** One more than the highest sort_order on the site, so a new floor goes on top. */
    public function nextSortOrder(int $siteId): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(sort_order) + 1, 0) FROM floors WHERE site_id = ?');
        $stmt->execute([$siteId]);
        return (int) $stmt->fetchColumn();
    }

    public function createFloor(int $siteId, string $label, int $sortOrder): int
    {
        $this->run('INSERT INTO floors (site_id, label, sort_order) VALUES (?, ?, ?)', [$siteId, $label, $sortOrder],
            "A floor called \"$label\" already exists on this site.");
        return (int) $this->pdo->lastInsertId();
    }

    public function updateFloor(int $id, string $label, int $sortOrder): void
    {
        $this->run('UPDATE floors SET label = ?, sort_order = ? WHERE id = ?', [$label, $sortOrder, $id],
            "A floor called \"$label\" already exists on this site.");
    }

    public function deleteFloor(int $id): void
    {
        $this->run('DELETE FROM floors WHERE id = ?', [$id], 'The floor still has units, so it cannot be deleted.');
    }

    /** The unit takes its site from the floor, so the two can never disagree. */
    public function createUnit(int $floorId, string $name, string $type): int
    {
        $this->run('INSERT INTO units (floor_id, site_id, name, type) SELECT id, site_id, ?, ? FROM floors WHERE id = ?',
            [$name, $type, $floorId], "A unit called \"$name\" already exists on this floor.");
        return (int) $this->pdo->lastInsertId();
    }

    public function updateUnit(int $id, string $name, string $type): void
    {
        $this->run('UPDATE units SET name = ?, type = ? WHERE id = ?', [$name, $type, $id],
            "A unit called \"$name\" already exists on this floor.");
    }

    public function deleteUnit(int $id): void
    {
        $this->run('DELETE FROM units WHERE id = ?', [$id], 'The unit still has rooms, so it cannot be deleted.');
    }

    /** @param list<mixed> $params */
    private function run(string $sql, array $params, string $conflictMessage): void
    {
        try {
            $this->pdo->prepare($sql)->execute($params);
        } catch (PDOException $e) {
            if ((string) ($e->errorInfo[0] ?? $e->getCode()) === '23000') {
                throw new ConflictException($conflictMessage);
            }
            throw $e;
        }
    }

    private function count(string $sql, int $id): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, name: string, type: string, type_label: ?string, created_by: ?int, created_at: string}
     */
    private static function castSite(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'type' => (string) $row['type'],
            'type_label' => isset($row['type_label']) ? (string) $row['type_label'] : null,
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, site_id: int, label: string, sort_order: int}
     */
    private static function castFloor(array $row): array
    {
        return ['id' => (int) $row['id'], 'site_id' => (int) $row['site_id'], 'label' => (string) $row['label'], 'sort_order' => (int) $row['sort_order']];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{id: int, floor_id: int, site_id: int, name: string, type: string, zone_count: int}
     */
    private static function castUnit(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'floor_id' => (int) $row['floor_id'],
            'site_id' => (int) $row['site_id'],
            'name' => (string) $row['name'],
            'type' => (string) $row['type'],
            'zone_count' => (int) $row['zone_count'],
        ];
    }
}
