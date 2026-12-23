<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\SpaceScope;
use PDO;
use Throwable;

/** SQL for real sensors (CR-001, SCRUM-99): their keys, and the readings they send. */
class SensorRepository
{
    private readonly SpaceScope $scope;

    /**
     * CR-002: $scope keeps the key pages (find a device or room by name, list and revoke keys) to the building
     * operator's Spaces. Without one (a sensor sending a reading, the CLI), every site.
     */
    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
    }

    /** @return array{id: int, name: string, rated_watt: int}|null */
    public function deviceByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare('SELECT d.id, d.name, d.rated_watt FROM devices d JOIN zones z ON z.id = d.zone_id
                                     WHERE d.name = ? AND ' . $this->scope->sql('z.site_id') . ' ORDER BY d.id LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'rated_watt' => (int) $row['rated_watt']];
    }

    /** @return array{id: int, name: string}|null */
    public function zoneByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM zones WHERE name = ? AND ' . $this->scope->sql('site_id') . ' ORDER BY id LIMIT 1');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        return $row === false ? null : ['id' => (int) $row['id'], 'name' => (string) $row['name']];
    }

    public function createKey(?int $deviceId, ?int $zoneId, string $hash): int
    {
        $this->pdo->prepare('INSERT INTO sensor_keys (device_id, zone_id, key_hash) VALUES (?, ?, ?)')
            ->execute([$deviceId, $zoneId, $hash]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * The key with this hash, if not revoked, with the name of what it reports on.
     *
     * @return array{id: int, device_id: ?int, zone_id: ?int, target: string, rated_watt: ?int}|null
     */
    public function activeKey(string $hash): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT k.id, k.device_id, k.zone_id, COALESCE(d.name, z.name) AS target, d.rated_watt
             FROM sensor_keys k
             LEFT JOIN devices d ON d.id = k.device_id
             LEFT JOIN zones z ON z.id = k.zone_id
             WHERE k.key_hash = ? AND k.revoked_at IS NULL'
        );
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'device_id' => $row['device_id'] === null ? null : (int) $row['device_id'],
            'zone_id' => $row['zone_id'] === null ? null : (int) $row['zone_id'],
            'target' => (string) $row['target'],
            'rated_watt' => $row['rated_watt'] === null ? null : (int) $row['rated_watt'],
        ];
    }

    /**
     * Counts one request in the key's current minute, in one statement, and returns the count
     * including this one. A new minute starts the count again.
     */
    public function countRequest(int $keyId, string $now, string $minuteAgo): int
    {
        $this->pdo->prepare(
            'UPDATE sensor_keys SET
                window_count = IF(window_start IS NULL OR window_start <= ?, 1, window_count + 1),
                window_start = IF(window_start IS NULL OR window_start <= ?, ?, window_start),
                last_used_at = ?
             WHERE id = ?'
        )->execute([$minuteAgo, $minuteAgo, $now, $now, $keyId]);
        $stmt = $this->pdo->prepare('SELECT window_count FROM sensor_keys WHERE id = ?');
        $stmt->execute([$keyId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Stores the device's watts for the minute that starts at $minute, replacing a reading already
     * there (one reading per device per minute, so kWh = SUM(watts) / 60000 stays right), marks the
     * device as reporting and adds up its hour again. Three steps, each committed on its own: the clock's
     * tick locks readings, devices and hours in another order, and holding two of them here could deadlock.
     */
    public function storeWatts(int $deviceId, float $watts, string $minute, string $now): void
    {
        $this->inTransaction(function () use ($deviceId, $watts, $minute): void {
            $update = $this->pdo->prepare('UPDATE energy_readings SET watts = ? WHERE device_id = ? AND sim_time = ?');
            $update->execute([$watts, $deviceId, $minute]);
            if ($update->rowCount() === 0 && !$this->hasReading($deviceId, $minute)) {
                $this->pdo->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
                    ->execute([$deviceId, $watts, $minute]);
            }
        });
        $this->pdo->prepare('UPDATE devices SET sensor_seen_at = ? WHERE id = ?')->execute([$now, $deviceId]);
        (new EnergyHoursRepository($this->pdo))->rollUpDevice($deviceId, $minute);
    }

    /** Logs the zone's occupancy from its sensor and marks the zone as reporting, like a QR check-in. */
    public function storeOccupancy(int $zoneId, bool $occupied, string $at, string $now): void
    {
        $this->inTransaction(function () use ($zoneId, $occupied, $at, $now): void {
            $this->pdo->prepare(
                'UPDATE zones SET occupied = ?, last_occupied_at = IF(? = 1, ?, last_occupied_at), sensor_seen_at = ? WHERE id = ?'
            )->execute([(int) $occupied, (int) $occupied, $now, $now, $zoneId]);
            $this->pdo->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SENSOR', ?)")
                ->execute([$zoneId, (int) $occupied, $at]);
        });
    }

    /** @return list<array{id: int, target: string, kind: string, created_at: string, last_used_at: ?string, revoked_at: ?string}> */
    public function listKeys(): array
    {
        $rows = $this->pdo->query(
            "SELECT k.id, COALESCE(d.name, z.name) AS target, IF(k.device_id IS NULL, 'zone', 'device') AS kind,
                    k.created_at, k.last_used_at, k.revoked_at
             FROM sensor_keys k
             LEFT JOIN devices d ON d.id = k.device_id
             LEFT JOIN zones z ON z.id = COALESCE(k.zone_id, d.zone_id)
             WHERE " . $this->scope->sql('z.site_id') . "
             ORDER BY k.revoked_at IS NOT NULL, target, k.id"
        )->fetchAll();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'target' => (string) $r['target'],
            'kind' => (string) $r['kind'],
            'created_at' => (string) $r['created_at'],
            'last_used_at' => $r['last_used_at'],
            'revoked_at' => $r['revoked_at'],
        ], $rows);
    }

    /** True if an active key with this id was revoked now. */
    public function revokeKey(int $id, string $now): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE sensor_keys k LEFT JOIN devices d ON d.id = k.device_id LEFT JOIN zones z ON z.id = COALESCE(k.zone_id, d.zone_id)
             SET k.revoked_at = ? WHERE k.id = ? AND k.revoked_at IS NULL AND ' . $this->scope->sql('z.site_id')
        );
        $stmt->execute([$now, $id]);
        return $stmt->rowCount() === 1;
    }

    private function hasReading(int $deviceId, string $minute): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM energy_readings WHERE device_id = ? AND sim_time = ?');
        $stmt->execute([$deviceId, $minute]);
        return $stmt->fetchColumn() !== false;
    }

    private function inTransaction(callable $work): void
    {
        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
