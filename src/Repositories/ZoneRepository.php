<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Exceptions\ConflictException;
use PDO;
use PDOException;

final class ZoneRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * occupied follows the simulation: the latest occupancy_log row at or before the simulated
     * time, empty if none; only without a sim_state row does zones.occupied count.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllWithDeviceCount(): array
    {
        $sql = 'SELECT z.id, z.name, z.floor, z.type, z.description,
                       CASE WHEN s.id IS NULL THEN z.occupied
                            ELSE COALESCE((SELECT o.occupied FROM occupancy_log o
                                           WHERE o.zone_id = z.id AND o.sim_time <= s.sim_time
                                           ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0)
                       END AS occupied,
                       z.last_occupied_at, z.qr_token, z.created_at,
                       COUNT(d.id) AS device_count
                FROM zones z
                LEFT JOIN sim_state s ON s.id = 1
                LEFT JOIN devices d ON d.zone_id = z.id
                GROUP BY z.id, s.id, s.sim_time
                ORDER BY z.floor ASC, z.name ASC';

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['floor'] = (int) $row['floor'];
            $row['occupied'] = (bool) $row['occupied'];
            $row['device_count'] = (int) $row['device_count'];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT z.id, z.name, z.floor, z.type, z.description,
                       CASE WHEN s.id IS NULL THEN z.occupied
                            ELSE COALESCE((SELECT o.occupied FROM occupancy_log o
                                           WHERE o.zone_id = z.id AND o.sim_time <= s.sim_time
                                           ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0)
                       END AS occupied,
                       z.last_occupied_at, z.qr_token, z.created_at,
                       COUNT(d.id) AS device_count
                FROM zones z
                LEFT JOIN sim_state s ON s.id = 1
                LEFT JOIN devices d ON d.zone_id = z.id
                WHERE z.id = ?
                GROUP BY z.id, s.id, s.sim_time';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['floor'] = (int) $row['floor'];
        $row['occupied'] = (bool) $row['occupied'];
        $row['device_count'] = (int) $row['device_count'];

        return $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM zones WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    public function countDevices(int $zoneId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices WHERE zone_id = ?');
        $stmt->execute([$zoneId]);

        return (int) $stmt->fetchColumn();
    }

    public function create(string $name, int $floor, string $type, string $description, string $qrToken): int
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO zones (name, floor, type, description, qr_token)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $floor, $type, $description, $qrToken]);

            return (int) $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('A zone conflict occurred while creating the zone.', 0, $e);
            }

            throw $e;
        }
    }

    public function update(int $id, string $name, int $floor, string $type, string $description): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'UPDATE zones
                 SET name = ?, floor = ?, type = ?, description = ?
                 WHERE id = ?'
            );
            $stmt->execute([$name, $floor, $type, $description, $id]);
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('A zone conflict occurred while updating the zone.', 0, $e);
            }

            throw $e;
        }
    }

    public function delete(int $id): void
    {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM zones WHERE id = ?');
            $stmt->execute([$id]);
        } catch (PDOException $e) {
            if ($this->isIntegrityConflict($e)) {
                throw new ConflictException('Zone cannot be deleted while devices still belong to it.', 0, $e);
            }

            throw $e;
        }
    }

    private function isIntegrityConflict(PDOException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

        return $sqlState === '23000';
    }
}
