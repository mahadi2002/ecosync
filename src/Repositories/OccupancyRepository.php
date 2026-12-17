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

    /** @return array{id: int, name: string, floor: string, occupied: bool}|null the zone whose QR code holds this token */
    public function findZoneByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, floor, occupied FROM zones WHERE qr_token = ?');
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'floor' => (string) $row['floor'],
            'occupied' => (int) $row['occupied'] === 1,
        ];
    }

    /** The simulated clock, or null before migration 003 is imported. */
    public function simTime(): ?string
    {
        $value = $this->pdo->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        return $value === false ? null : (string) $value;
    }

    /**
     * Marks the zone occupied or empty and writes one QR row to occupancy_log, both or neither.
     * last_occupied_at keeps the last real time the room was marked in use.
     */
    public function checkIn(int $zoneId, bool $occupied, string $simTime): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE zones SET occupied = ?, last_occupied_at = IF(? = 1, NOW(), last_occupied_at) WHERE id = ?'
            )->execute([(int) $occupied, (int) $occupied, $zoneId]);
            $this->pdo->prepare(
                "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'QR', ?)"
            )->execute([$zoneId, (int) $occupied, $simTime]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
