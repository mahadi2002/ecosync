<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;
use Throwable;

/** Zone occupancy from a QR check-in on a phone (FR-13, SCRUM-32). */
class OccupancyRepository
{
    /** A check-in nobody ended. After 12 hours it is forgotten: people walk out without saying so. */
    private const OPEN = "source = 'QR' AND occupied = 1 AND left_at IS NULL AND created_at > NOW() - INTERVAL 12 HOUR";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{id: int, name: string, floor: string, floor_name: ?string, occupied: bool, owner_id: ?int, is_default: bool, site_id: int, caretaker_code: ?string}|null the zone whose QR code holds this token */
    public function findZoneByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT z.id, z.name, z.floor, z.occupied, z.site_id, s.caretaker_code, s.created_by, s.id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default, f.label AS floor_name FROM zones z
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
            'owner_id' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            'is_default' => (int) $row['is_default'] === 1,
            'site_id' => (int) $row['site_id'],
            'caretaker_code' => $row['caretaker_code'] !== null ? (string) $row['caretaker_code'] : null,
        ];
    }

    /** QR check-ins of one room in the last minute, real time. */
    public function recentCheckIns(int $zoneId): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM occupancy_log WHERE zone_id = ? AND source = 'QR' AND created_at > NOW() - INTERVAL 1 MINUTE");
        $stmt->execute([$zoneId]);
        return (int) $stmt->fetchColumn();
    }

    /** The time in the room's place (CR-007), or null if its clock has no row. */
    public function simTime(int $zoneId): ?string
    {
        return (new ClockRepository($this->pdo))->ofZone($zoneId);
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
     * @param string|null $visitor the browser that checked in, which may end this check-in later (leave)
     * @return string the time written to occupancy_log
     */
    public function checkIn(int $zoneId, bool $occupied, string $fallbackTime, ?string $visitor = null): string
    {
        $this->pdo->beginTransaction();
        try {
            $at = $this->lockedTime($zoneId, $fallbackTime);
            $this->write($zoneId, $occupied, $at, $occupied ? $visitor : null);
            $this->pdo->commit();
            return $at;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** True while this browser has a check-in in the room that it has not ended. */
    public function hasCheckIn(int $zoneId, string $visitor): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM occupancy_log WHERE zone_id = ? AND visitor = ? AND ' . self::OPEN . ' LIMIT 1');
        $stmt->execute([$zoneId, $visitor]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Ends this browser's own check-in (SEC-02). The room becomes empty only when nothing else says that it is in use:
     * no other open check-in since it was last empty, and not the sensor or the scenario.
     *
     * @return array{at: string, occupied: bool} the time, and whether the room stays in use
     */
    public function leave(int $zoneId, string $visitor, string $fallbackTime): array
    {
        $this->pdo->beginTransaction();
        try {
            $at = $this->lockedTime($zoneId, $fallbackTime);
            $this->pdo->prepare('UPDATE occupancy_log SET left_at = NOW() WHERE zone_id = ? AND visitor = ? AND ' . self::OPEN)
                ->execute([$zoneId, $visitor]);
            $others = $this->pdo->prepare(
                'SELECT 1 FROM occupancy_log WHERE zone_id = ? AND visitor IS NOT NULL AND ' . self::OPEN . ' AND sim_time <= ?
                    AND id > COALESCE((SELECT MAX(e.id) FROM occupancy_log e WHERE e.zone_id = ? AND e.occupied = 0 AND e.sim_time <= ?), 0) LIMIT 1'
            );
            $others->execute([$zoneId, $at, $zoneId, $at]);
            // The latest word of the sensor, the scenario or whoever marked the room empty: every row but the check-ins.
            $known = $this->pdo->prepare(
                "SELECT occupied FROM occupancy_log WHERE zone_id = ? AND sim_time <= ? AND NOT (source = 'QR' AND occupied = 1)
                 ORDER BY sim_time DESC, id DESC LIMIT 1"
            );
            $known->execute([$zoneId, $at]);
            $occupied = $others->fetchColumn() !== false || (int) $known->fetchColumn() === 1;
            if (!$occupied) {
                $this->write($zoneId, false, $at, null);
            }
            $this->pdo->commit();
            return ['at' => $at, 'occupied' => $occupied];
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /** The time in the room's place, under the lock a tick takes. */
    private function lockedTime(int $zoneId, string $fallbackTime): string
    {
        return (new ClockRepository($this->pdo))->lockForZone($zoneId) ?? $fallbackTime;
    }

    private function write(int $zoneId, bool $occupied, string $at, ?string $visitor): void
    {
        $this->pdo->prepare(
            'UPDATE zones SET occupied = ?, last_occupied_at = IF(? = 1, NOW(), last_occupied_at) WHERE id = ?'
        )->execute([(int) $occupied, (int) $occupied, $zoneId]);
        $this->pdo->prepare(
            "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time, visitor) VALUES (?, ?, 'QR', ?, ?)"
        )->execute([$zoneId, (int) $occupied, $at, $visitor]);
    }
}
