<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

final class DeviceRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAll(?int $zoneId = null): array
    {
        if ($zoneId !== null) {
            $sql = 'SELECT id, zone_id, name, category, rated_watt, watt_source, priority,
                           safety_critical, state, override_until, active_hours,
                           energy_kwh, created_at
                    FROM devices
                    WHERE zone_id = ?
                    ORDER BY id ASC';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$zoneId]);
        } else {
            $sql = 'SELECT id, zone_id, name, category, rated_watt, watt_source, priority,
                           safety_critical, state, override_until, active_hours,
                           energy_kwh, created_at
                    FROM devices
                    ORDER BY zone_id ASC, id ASC';
            $stmt = $this->pdo->query($sql);
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['zone_id'] = (int) $row['zone_id'];
            $row['rated_watt'] = (int) $row['rated_watt'];
            $row['safety_critical'] = (bool) $row['safety_critical'];
            $row['active_hours'] = (float) $row['active_hours'];
            $row['energy_kwh'] = (float) $row['energy_kwh'];
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $sql = 'SELECT id, zone_id, name, category, rated_watt, watt_source, priority,
                       safety_critical, state, override_until, active_hours,
                       energy_kwh, created_at
                FROM devices
                WHERE id = ?';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $row['id'] = (int) $row['id'];
        $row['zone_id'] = (int) $row['zone_id'];
        $row['rated_watt'] = (int) $row['rated_watt'];
        $row['safety_critical'] = (bool) $row['safety_critical'];
        $row['active_hours'] = (float) $row['active_hours'];
        $row['energy_kwh'] = (float) $row['energy_kwh'];

        return $row;
    }

    public function zoneExists(int $zoneId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM zones WHERE id = ? LIMIT 1');
        $stmt->execute([$zoneId]);

        return $stmt->fetchColumn() !== false;
    }

    public function create(
        int $zoneId,
        string $name,
        string $category,
        int $ratedWatt,
        string $priority,
        int $safetyCritical,
        string $wattSource = 'LABEL'
    ): int {
        $sql = 'INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, priority, safety_critical)
                VALUES (?, ?, ?, ?, ?, ?, ?)';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$zoneId, $name, $category, $ratedWatt, $wattSource, $priority, $safetyCritical]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $id,
        int $zoneId,
        string $name,
        string $category,
        int $ratedWatt,
        string $priority,
        int $safetyCritical,
        string $wattSource = 'LABEL'
    ): void {
        $sql = 'UPDATE devices
                SET zone_id = ?, name = ?, category = ?, rated_watt = ?, watt_source = ?,
                    priority = ?, safety_critical = ?
                WHERE id = ?';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$zoneId, $name, $category, $ratedWatt, $wattSource, $priority, $safetyCritical, $id]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM devices WHERE id = ?');
        $stmt->execute([$id]);
    }
}
