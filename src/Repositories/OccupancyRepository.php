<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

/** Zone occupancy from a QR check-in on a phone (FR-13, SCRUM-32). */
class OccupancyRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{id: int, name: string, floor: string, floor_name: ?string, occupied: bool}|null the zone whose QR code holds this token */
    public function findZoneByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT z.id, z.name, z.floor, z.occupied, f.label AS floor_name FROM zones z
             LEFT JOIN units u ON u.id = z.unit_id LEFT JOIN floors f ON f.id = u.floor_id
             JOIN sites s ON s.id = z.site_id LEFT JOIN users o ON o.id = s.created_by
             WHERE z.qr_token = ? AND s.parked_for IS NULL AND (o.id IS NULL OR o.status = \'ACTIVE\')');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'floor' => (string) $row['floor'],
            'floor_name' => $row['floor_name'] !== null ? (string) $row['floor_name'] : null,
            'occupied' => (int) $row['occupied'] === 1,
        ];
    }

    /** QR check-ins of one room in the last minute, real time. */
    public function recentCheckIns(int $zoneId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM occupancy_log WHERE zone_id = ? AND source = 'QR' AND created_at > NOW() - INTERVAL 1 MINUTE");
        $stmt->execute([$zoneId]);
        return (int) $stmt->fetchColumn();
    }

    /** The simulated clock, or null if sim_state has no row. */
    public function simTime(): ?string
    {
        $value = $this->pdo->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    /**
     * Occupied or not at $simTime, from the latest occupancy_log row at or before it,
     * the same way the simulation reads it. Null if the zone has no row yet.
     */
    public function occupiedAt(int $zoneId, string $simTime): ?bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT occupied FROM occupancy_log WHERE zone_id = ? AND sim_time <= ?
             ORDER BY sim_time DESC, id DESC LIMIT 1'
        );
        $stmt->execute([$zoneId, $simTime]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (int) $value === 1;
    }

    /**
     * Marks the zone occupied or empty and writes one QR row to occupancy_log, both or neither.
     * The row is stamped with the simulated clock, read under the same lock a tick takes,
     * so a tick cannot slip a later scenario row in between. Without a clock row,
     * $fallbackTime is used. last_occupied_at keeps the last real time the room was in use.
     *
     * @return string the time written to occupancy_log
     */
    public function checkIn(int $zoneId, bool $occupied, string $fallbackTime): string
    {
        $this->pdo->beginTransaction();
        try {
            $simTime = $this->pdo->query('SELECT sim_time FROM sim_state WHERE id = 1 FOR UPDATE')->fetchColumn();
            $at = $simTime === false ? $fallbackTime : (string) $simTime;
            $this->pdo->prepare(
                'UPDATE zones SET occupied = ?, last_occupied_at = IF(? = 1, NOW(), last_occupied_at) WHERE id = ?'
            )->execute([(int) $occupied, (int) $occupied, $zoneId]);
            $this->pdo->prepare(
                "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'QR', ?)"
            )->execute([$zoneId, (int) $occupied, $at]);
            $this->pdo->commit();
            return $at;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
