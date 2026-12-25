<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Simulation\PlaceClock;
use App\Database;
use App\Models\User;
use App\Services\SpaceScope;
use App\Exceptions\ConflictException;
use PDO;
use PDOException;
use Throwable;

final class ZoneRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /** The default site (UIU campus), or null when there is no site. */
    public function defaultSiteId(): ?int
    {
        $id = $this->pdo->query('SELECT ' . SiteRepository::DEFAULT_SITE_SQL)->fetchColumn();
        return $id === null || $id === false ? null : (int) $id;
    }

    /** CR-002: the Spaces $user may see, read from this repository's database. */
    public function scopeFor(User $user): SpaceScope
    {
        return SpaceScope::of($user, $this->pdo);
    }

    /**
     * The zone columns of the list and of findById. occupied follows the simulation: the latest
     * occupancy_log row at or before the time in its place, empty if none; only without a sim_state
     * row does zones.occupied count. SCRUM-110 adds the site, floor and unit (ids and names).
     */
    private const SELECT_SQL = 'SELECT z.id, z.name, z.floor, z.type, z.description,
                       CASE WHEN s.id IS NULL THEN z.occupied
                            ELSE COALESCE((SELECT o.occupied FROM occupancy_log o
                                           WHERE o.zone_id = z.id AND o.sim_time <= s.sim_time
                                           ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0)
                       END AS occupied,
                       z.last_occupied_at, z.qr_token, st.caretaker_code IS NOT NULL AS caretakers, z.created_at,
                       (SELECT COUNT(*) FROM devices d WHERE d.zone_id = z.id) AS device_count,
                       z.site_id, st.name AS site_name, st.type_label AS site_type_label, f.id AS floor_id, f.label AS floor_name,
                       z.unit_id, u.name AS unit_name
                FROM zones z
                LEFT JOIN sim_state s ON s.id = %s
                LEFT JOIN sites st ON st.id = z.site_id
                LEFT JOIN units u ON u.id = z.unit_id
                LEFT JOIN floors f ON f.id = u.floor_id';

    /** SELECT_SQL with each room's own clock (CR-007). */
    private static function select(): string
    {
        return sprintf(self::SELECT_SQL, PlaceClock::idSql('z.site_id'));
    }

    /**
     * By site, then floor (bottom up), unit and name.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllWithDeviceCount(): array
    {
        $stmt = $this->pdo->query(self::select() . ' ORDER BY z.site_id ASC, f.sort_order ASC, f.label ASC, u.name ASC, z.name ASC, z.id ASC');

        return array_map([self::class, 'cast'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::select() . ' WHERE z.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : self::cast($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function cast(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['floor'] = (int) $row['floor'];
        $row['occupied'] = (bool) $row['occupied'];
        $row['device_count'] = (int) $row['device_count'];
        $row['caretakers'] = (int) $row['caretakers'] === 1; // only they update the room by QR code
        foreach (['site_id', 'floor_id', 'unit_id'] as $key) {
            $row[$key] = $row[$key] === null ? null : (int) $row[$key];
        }

        return $row;
    }

    /**
     * The zone with this name in the site, by default the default site (names are unique per
     * site, SCRUM-110).
     *
     * @return array<string, mixed>|null
     */
    public function findByName(string $name, ?int $siteId = null): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM zones WHERE name = ? AND site_id = COALESCE(?, ' . SiteRepository::DEFAULT_SITE_SQL . ')');
        $stmt->execute([$name, $siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function countDevices(int $zoneId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices WHERE zone_id = ?');
        $stmt->execute([$zoneId]);

        return (int) $stmt->fetchColumn();
    }

    /** Without a site id the zone goes to the default site, without a unit. */
    public function create(string $name, int $floor, string $type, string $description, string $qrToken, ?int $siteId = null, ?int $unitId = null): int
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token)
                 VALUES (COALESCE(?, ' . SiteRepository::DEFAULT_SITE_SQL . '), ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$siteId, $unitId, $name, $floor, $type, $description, $qrToken]);

            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('A zone conflict occurred while creating the zone.');
            }

            throw $e;
        }
    }

    /** Without a site id the zone keeps its site and unit. */
    /** Runs $work while no other request can change this room (S-9). @param callable(): void $work */
    public function whileLocked(int $id, callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM zones WHERE id = ? FOR UPDATE')->execute([$id]);
            $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function update(int $id, string $name, int $floor, string $type, string $description, ?int $siteId = null, ?int $unitId = null): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE zones
                 SET site_id = COALESCE(?, site_id), unit_id = IF(? IS NULL, unit_id, ?),
                     name = ?, floor = ?, type = ?, description = ?
                 WHERE id = ?'
            );
            $stmt->execute([$siteId, $siteId, $unitId, $name, $floor, $type, $description, $id]);
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('A zone conflict occurred while updating the zone.');
            }

            throw $e;
        }
    }

    /** SEC-02: a new check-in token. The old one stops working with this one statement. */
    public function replaceQrToken(int $id, int $siteId, string $token): bool
    {
        $stmt = $this->pdo->prepare('UPDATE zones SET qr_token = ? WHERE id = ? AND site_id = ?');
        $stmt->execute([$token, $id, $siteId]);
        return $stmt->rowCount() === 1;
    }

    public function delete(int $id): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM zones WHERE id = ?');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('Zone cannot be deleted while devices still belong to it.');
            }

            throw $e;
        }
    }

    /**
     * Where a room in this unit goes: its site, the site's creator, the floor's sort order, and
     * whether it is the default site. Null if there is no such unit.
     *
     * @return array{unit_id: int, site_id: int, created_by: ?int, sort_order: int, is_default: bool}|null
     */
    public function unitPlacement(int $unitId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id AS unit_id, u.site_id, st.created_by, f.sort_order, u.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM units u JOIN floors f ON f.id = u.floor_id JOIN sites st ON st.id = u.site_id
             WHERE u.id = ?'
        );
        $stmt->execute([$unitId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'unit_id' => (int) $row['unit_id'],
            'site_id' => (int) $row['site_id'],
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'sort_order' => (int) $row['sort_order'],
            'is_default' => (int) $row['is_default'] === 1,
        ];
    }

    /**
     * The site's creator and whether it is the default site, for a permission check.
     *
     * @return array{created_by: ?int, is_default: bool}|null
     */
    public function siteAccess(int $siteId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT created_by, id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default FROM sites WHERE id = ?');
        $stmt->execute([$siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : [
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'is_default' => (int) $row['is_default'] === 1,
        ];
    }

    /**
     * The unit "Floor N" on the floor "Floor N" of the default site, made if missing. Rooms added
     * the old way (a floor number and no unit) go there, the same as migration 012 placed the
     * rooms that existed before it.
     *
     * @return array{site_id: int, unit_id: int}
     */
    public function defaultUnitForFloor(int $floor): array
    {
        $siteId = $this->pdo->query('SELECT ' . SiteRepository::DEFAULT_SITE_SQL)->fetchColumn();
        if ($siteId === null || $siteId === false) {
            throw new ConflictException('There is no site yet. Import database/migrations/012_sites_floors_units.sql.');
        }
        $siteId = (int) $siteId;
        $label = 'Floor ' . $floor;
        // ON DUPLICATE KEY ... id = id: an existing floor or unit is kept as it is.
        $this->pdo->prepare('INSERT INTO floors (site_id, label, sort_order) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = id')
            ->execute([$siteId, $label, max(-32768, min(32767, $floor))]); // sort_order is a SMALLINT
        $stmt = $this->pdo->prepare('SELECT id FROM floors WHERE site_id = ? AND label = ?');
        $stmt->execute([$siteId, $label]);
        $floorId = (int) $stmt->fetchColumn();

        $this->pdo->prepare("INSERT INTO units (floor_id, site_id, name, type) VALUES (?, ?, ?, 'OTHER') ON DUPLICATE KEY UPDATE id = id")
            ->execute([$floorId, $siteId, $label]);
        $stmt = $this->pdo->prepare('SELECT id FROM units WHERE floor_id = ? AND name = ?');
        $stmt->execute([$floorId, $label]);

        return ['site_id' => $siteId, 'unit_id' => (int) $stmt->fetchColumn()];
    }

    /** @return list<int> the places $userId owns, oldest first (parked ones are left out) */
    public function ownedSiteIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT id FROM sites WHERE created_by = ? AND parked_for IS NULL ORDER BY id');
        $stmt->execute([$userId]);
        return array_map(intval(...), $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<int> the sites that hold what is set aside from the places $userId owns (CR-005) */
    public function setAsideSiteIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT p.id FROM sites p JOIN sites s ON s.id = p.parked_for WHERE s.created_by = ? ORDER BY p.id');
        $stmt->execute([$userId]);
        return array_map(intval(...), $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * A floor of the place by its name: its number and the unit with the most rooms.
     *
     * @return array{floor: int, unit_id: int}|null
     */
    public function floorByName(int $siteId, string $name): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT f.sort_order, u.id FROM floors f JOIN units u ON u.floor_id = f.id WHERE f.site_id = ? AND f.label = ?
             ORDER BY (SELECT COUNT(*) FROM zones z WHERE z.unit_id = u.id) DESC, u.id LIMIT 1'
        );
        $stmt->execute([$siteId, $name]);
        $row = $stmt->fetch(PDO::FETCH_NUM);
        return $row === false ? null : ['floor' => (int) $row[0], 'unit_id' => (int) $row[1]];
    }

    /**
     * Where a room on floor $floor of a place goes: the unit most of that floor's rooms are in, else the floor's first
     * unit, else a new floor ("Ground floor" or "Floor N") with one unit of the same name.
     */
    public function unitForFloor(int $siteId, int $floor): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT unit_id FROM zones WHERE site_id = ? AND floor = ? AND unit_id IS NOT NULL GROUP BY unit_id ORDER BY COUNT(*) DESC, unit_id LIMIT 1'
        );
        $stmt->execute([$siteId, $floor]);
        $unitId = $stmt->fetchColumn();
        if ($unitId !== false) {
            return (int) $unitId;
        }
        $order = max(-32768, min(32767, $floor)); // sort_order is a SMALLINT
        $label = $floor === 0 ? 'Ground floor' : 'Floor ' . $floor;
        $stmt = $this->pdo->prepare(
            'SELECT u.id FROM floors f JOIN units u ON u.floor_id = f.id WHERE f.site_id = ? AND (f.label = ? OR f.sort_order = ?) ORDER BY f.label = ? DESC, u.id LIMIT 1'
        );
        $stmt->execute([$siteId, $label, $order, $label]);
        $unitId = $stmt->fetchColumn();
        if ($unitId !== false) {
            return (int) $unitId;
        }
        $this->pdo->prepare('INSERT INTO floors (site_id, label, sort_order) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = id')
            ->execute([$siteId, $label, $order]);
        $stmt = $this->pdo->prepare('SELECT id FROM floors WHERE site_id = ? AND label = ?');
        $stmt->execute([$siteId, $label]);
        $floorId = (int) $stmt->fetchColumn();
        $this->pdo->prepare("INSERT INTO units (floor_id, site_id, name, type) VALUES (?, ?, ?, 'OTHER')")->execute([$floorId, $siteId, $label]);
        return (int) $this->pdo->lastInsertId();
    }

    private function isIntegrityConflict(PDOException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return $sqlState === '23000';
    }
}
