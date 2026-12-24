<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\SpaceScope;
use PDO;
use Throwable;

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
    public function findAll(?int $zoneId = null, ?SpaceScope $scope = null): array
    {
        // CR-002: only devices in the viewer's Spaces.
        $inScope = ($scope ?? SpaceScope::everything())->sql('z.site_id');
        $columns = 'SELECT d.id, d.zone_id, d.name, d.category, d.rated_watt, d.watt_source, d.priority,
                           d.safety_critical, d.state, d.override_until, d.active_hours,
                           d.energy_kwh, d.created_at
                    FROM devices d JOIN zones z ON z.id = d.zone_id
                    WHERE ' . $inScope;
        if ($zoneId !== null) {
            $stmt = $this->pdo->prepare($columns . ' AND d.zone_id = ? ORDER BY d.id ASC');
            $stmt->execute([$zoneId]);
        } else {
            $stmt = $this->pdo->query($columns . ' ORDER BY d.zone_id ASC, d.id ASC');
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

    /**
     * The site a zone belongs to and who created it (SCRUM-112), for the device permission check.
     *
     * @return array{site_id: int, created_by: ?int, is_default: bool}|null null when the zone does not exist
     */
    public function zoneAccess(int $zoneId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.site_id, st.created_by, z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM zones z JOIN sites st ON st.id = z.site_id WHERE z.id = ?'
        );
        $stmt->execute([$zoneId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'site_id' => (int) $row['site_id'],
            'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
            'is_default' => (int) $row['is_default'] === 1,
        ];
    }

    public function countOwnedBy(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.created_by = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(
        int $zoneId,
        string $name,
        string $category,
        int $ratedWatt,
        string $priority,
        int $safetyCritical,
        string $wattSource = 'LABEL',
        string $state = 'OFF'
    ): int {
        $sql = 'INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, priority, safety_critical, state)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$zoneId, $name, $category, $ratedWatt, $wattSource, $priority, $safetyCritical, $state]);

        return (int) $this->pdo->lastInsertId();
    }

    /** Runs $work while no other request can change this device (S-9). @param callable(): void $work */
    public function whileLocked(int $id, callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM devices WHERE id = ? FOR UPDATE')->execute([$id]);
            $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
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
