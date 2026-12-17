<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class ZoneRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAllWithDeviceCount(): array
    {
        $sql = 'SELECT z.id, z.name, z.floor, z.type, z.description, z.occupied,
                       z.last_occupied_at, z.qr_token, z.created_at,
                       COUNT(d.id) AS device_count
                FROM zones z
                LEFT JOIN devices d ON d.zone_id = z.id
                GROUP BY z.id
                ORDER BY z.floor ASC, z.name ASC';

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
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
        $sql = 'SELECT z.id, z.name, z.floor, z.type, z.description, z.occupied,
                       z.last_occupied_at, z.qr_token, z.created_at,
                       COUNT(d.id) AS device_count
                FROM zones z
                LEFT JOIN devices d ON d.zone_id = z.id
                WHERE z.id = ?
                GROUP BY z.id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];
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

    public function create(string $name, string $floor, string $type, ?string $description, string $qrToken): int
    {
        $sql = 'INSERT INTO zones (name, floor, type, description, qr_token)
                VALUES (?, ?, ?, ?, ?)';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$name, $floor, $type, $description, $qrToken]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, string $floor, string $type, ?string $description): void
    {
        $sql = 'UPDATE zones
                SET name = ?, floor = ?, type = ?, description = ?
                WHERE id = ?';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$name, $floor, $type, $description, $id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM zones WHERE id = ?');
        $stmt->execute([$id]);
    }
}
