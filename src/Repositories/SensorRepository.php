<?php
declare(strict_types=1);

namespace App\Repositories;

use App\AppMode;
use App\Services\SpaceScope;
use DateTimeImmutable;
use PDO;
use PDOException;
use Throwable;

/** SQL for real sensors (CR-001, SCRUM-99): their keys, and the readings they send. */
class SensorRepository
{
    /** CR-005: not a room that is set aside. Its keys can be listed and revoked, but nothing new is connected to it. */
    private const IN_USE = 'z.site_id NOT IN (SELECT id FROM sites WHERE parked_for IS NOT NULL)';

    private readonly SpaceScope $scope;
    private readonly bool $live;

    /**
     * CR-002: $scope keeps the key pages (find a device or room, list and revoke keys) to the places the user
     * owns. Without one (a sensor sending a reading, the MQTT bridge, the CLI), every site.
     * $live: null reads APP_MODE; tests pass it.
     */
    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null, ?bool $live = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
        $this->live = $live ?? AppMode::isLive();
    }

    /** The default place (the UIU building), or null when there is none. */
    public function defaultSiteId(): ?int
    {
        $id = $this->pdo->query('SELECT ' . SiteRepository::DEFAULT_SITE_SQL)->fetchColumn();
        return $id === null || $id === false ? null : (int) $id;
    }

    /**
     * The devices with this id or this name, at most two: two places, or one, can each have an "AC", and the
     * caller must never guess which one is meant.
     *
     * @return list<array{id: int, name: string, site_id: int, rated_watt: int}>
     */
    public function devices(int|string $idOrName, ?int $siteId = null): array
    {
        $stmt = $this->pdo->prepare('SELECT d.id, d.name, z.site_id, d.rated_watt FROM devices d JOIN zones z ON z.id = d.zone_id
                                     WHERE ' . (is_int($idOrName) ? 'd.id' : 'd.name') . ' = ? AND z.site_id = COALESCE(?, z.site_id)
                                       AND ' . self::IN_USE . ' AND ' . $this->scope->sql('z.site_id') . ' ORDER BY d.id LIMIT 2');
        $stmt->execute([$idOrName, $siteId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'site_id' => (int) $r['site_id'], 'rated_watt' => (int) $r['rated_watt'],
        ], $stmt->fetchAll());
    }

    /**
     * The rooms with this id or this name, at most two (names are unique inside one place).
     *
     * @return list<array{id: int, name: string, site_id: int}>
     */
    public function zones(int|string $idOrName, ?int $siteId = null): array
    {
        $stmt = $this->pdo->prepare('SELECT z.id, z.name, z.site_id FROM zones z WHERE ' . (is_int($idOrName) ? 'z.id' : 'z.name') . ' = ?
                                     AND z.site_id = COALESCE(?, z.site_id) AND ' . self::IN_USE . ' AND ' . $this->scope->sql('z.site_id') . ' ORDER BY z.id LIMIT 2');
        $stmt->execute([$idOrName, $siteId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'site_id' => (int) $r['site_id'],
        ], $stmt->fetchAll());
    }

    /**
     * Keys in the scope: how many work now, and how many were made since $since.
     *
     * @return array{active: int, recent: int}
     */
    public function countKeys(string $since): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(k.revoked_at IS NULL), 0) AS active, COALESCE(SUM(k.created_at > ?), 0) AS recent
             FROM sensor_keys k LEFT JOIN devices d ON d.id = k.device_id LEFT JOIN zones z ON z.id = COALESCE(k.zone_id, d.zone_id)
             WHERE ' . $this->scope->sql('z.site_id')
        );
        $stmt->execute([$since]);
        $row = $stmt->fetch();
        return ['active' => (int) $row['active'], 'recent' => (int) $row['recent']];
    }

    /** False for a request made by a person, whose keys are limited; true for the CLI and the tests. */
    public function isUnlimited(): bool
    {
        return $this->scope->isEverything();
    }

    public function createKey(?int $deviceId, ?int $zoneId, string $hash): int
    {
        $this->pdo->prepare('INSERT INTO sensor_keys (device_id, zone_id, key_hash) VALUES (?, ?, ?)')
            ->execute([$deviceId, $zoneId, $hash]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * The key with this hash, if not revoked and if the owner of its place is active, with the name of what it
     * reports on. A place without an owner keeps its keys (bin/sensor-key.php).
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
             JOIN zones room ON room.id = COALESCE(k.zone_id, d.zone_id)
             JOIN sites s ON s.id = room.site_id
             LEFT JOIN users u ON u.id = s.created_by
             WHERE k.key_hash = ? AND k.revoked_at IS NULL AND (u.id IS NULL OR u.status = \'ACTIVE\')'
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

    /** False while the place's owner is not active: its sensors are not listened to. A place without an owner is fine. */
    public function ownerIsActive(int $siteId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM sites s JOIN users u ON u.id = s.created_by WHERE s.id = ? AND u.status <> 'ACTIVE'");
        $stmt->execute([$siteId]);
        return $stmt->fetchColumn() === false;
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
     * Stores the device's watts for the minute that starts at $minute, replacing a reading already there, and marks
     * the device as reporting. The reading always counts on the real clock (MeterRepository). Where the
     * place follows the real clock too (every place but UIU, and all of them in live mode, CR-007) it also goes into
     * energy_readings and its hour; a real reading never lands in UIU's simulated day (J3-1). Each step is committed on its own: the clock's tick locks
     * readings, devices and hours in another order, and holding two of them here could deadlock.
     */
    public function storeWatts(int $deviceId, float $watts, string $minute, string $now): void
    {
        (new MeterRepository($this->pdo))->store($deviceId, $watts, $minute);
        $this->pdo->prepare('UPDATE devices SET sensor_seen_at = ? WHERE id = ?')->execute([$now, $deviceId]);
        if (!$this->live && $this->siteOf($deviceId) === $this->defaultSiteId()) {
            return;
        }
        $this->inTransaction(function () use ($deviceId, $watts, $minute): void {
            $update = $this->pdo->prepare('UPDATE energy_readings SET watts = ? WHERE device_id = ? AND sim_time = ?');
            $update->execute([$watts, $deviceId, $minute]);
            if ($update->rowCount() === 0 && !$this->hasReading($deviceId, $minute)) {
                $this->pdo->prepare('INSERT INTO energy_readings (device_id, watts, sim_time) VALUES (?, ?, ?)')
                    ->execute([$deviceId, $watts, $minute]);
            }
        });
        (new EnergyHoursRepository($this->pdo))->rollUpDevice($deviceId, $minute);
    }

    /**
     * Marks the zone as reporting, and logs its occupancy when that is news: a sensor may repeat itself every second,
     * and a row that says what the sensor's row before it said changes nothing for a reader of the log.
     */
    public function storeOccupancy(int $zoneId, bool $occupied, string $at, string $now): void
    {
        $this->inTransaction(function () use ($zoneId, $occupied, $at, $now): void {
            $this->pdo->prepare(
                'UPDATE zones SET occupied = ?, last_occupied_at = IF(? = 1, ?, last_occupied_at), sensor_seen_at = ? WHERE id = ?'
            )->execute([(int) $occupied, (int) $occupied, $now, $now, $zoneId]);
            // The UPDATE above holds the room's row, so two readings at once cannot both miss the other's row here.
            $last = $this->pdo->prepare('SELECT occupied, source FROM occupancy_log WHERE zone_id = ? AND sim_time <= ? ORDER BY sim_time DESC, id DESC LIMIT 1');
            $last->execute([$zoneId, $at]);
            $row = $last->fetch();
            if ($row !== false && $row['source'] === 'SENSOR' && (bool) $row['occupied'] === $occupied) {
                return;
            }
            $this->pdo->prepare("INSERT INTO occupancy_log (zone_id, occupied, source, sim_time) VALUES (?, ?, 'SENSOR', ?)")
                ->execute([$zoneId, (int) $occupied, $at]);
        });
    }

    /** @return list<array{id: int, target: string, target_id: int, kind: string, room: ?string, site_id: ?int, site_name: ?string, set_aside: bool, created_at: string, last_used_at: ?string, revoked_at: ?string, meter: array{watts: ?float, last_at: string, silent: bool, kwh_today: float}|null}> meter: what a working device key measured today */
    public function listKeys(DateTimeImmutable $now): array
    {
        $rows = $this->pdo->query(
            "SELECT k.id, COALESCE(d.name, z.name) AS target, COALESCE(k.device_id, k.zone_id) AS target_id, IF(k.device_id IS NULL, 'zone', 'device') AS kind,
                    z.name AS room, z.site_id, s.name AS site_name, s.parked_for IS NOT NULL AS set_aside, k.created_at, k.last_used_at, k.revoked_at,
                    IF(k.revoked_at IS NULL, k.device_id, NULL) AS meter_of, d.sensor_seen_at
             FROM sensor_keys k
             LEFT JOIN devices d ON d.id = k.device_id
             LEFT JOIN zones z ON z.id = COALESCE(k.zone_id, d.zone_id)
             LEFT JOIN sites s ON s.id = z.site_id
             WHERE " . $this->scope->sql('z.site_id') . "
             ORDER BY k.revoked_at IS NOT NULL, target, k.id"
        )->fetchAll();
        $meters = (new MeterRepository($this->pdo))->today(array_column(array_filter($rows, static fn (array $r): bool => $r['meter_of'] !== null), 'sensor_seen_at', 'meter_of'), $now);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'target' => (string) $r['target'],
            'target_id' => (int) $r['target_id'],
            'kind' => (string) $r['kind'],
            'room' => $r['room'],
            'site_id' => $r['site_id'] === null ? null : (int) $r['site_id'],
            'site_name' => $r['site_name'],
            'set_aside' => (int) $r['set_aside'] === 1,
            'created_at' => (string) $r['created_at'],
            'last_used_at' => $r['last_used_at'],
            'revoked_at' => $r['revoked_at'],
            'meter' => $r['meter_of'] === null ? null : ($meters[(int) $r['meter_of']] ?? null),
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
        if ($stmt->rowCount() !== 1) {
            return false;
        }
        // Its last working key is gone, so the device has no meter now: it is not "silent", it goes back to the estimate.
        // Not for a room: its last "empty" would then be believed for good (RuleEngineRepository::emptySince).
        $this->pdo->prepare(
            'UPDATE devices SET sensor_seen_at = NULL WHERE id = (SELECT device_id FROM sensor_keys WHERE id = ?)
                AND NOT EXISTS (SELECT 1 FROM sensor_keys k WHERE k.device_id = devices.id AND k.revoked_at IS NULL)'
        )->execute([$id]);
        return true;
    }

    private function siteOf(int $deviceId): int
    {
        $stmt = $this->pdo->prepare('SELECT z.site_id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.id = ?');
        $stmt->execute([$deviceId]);
        return (int) $stmt->fetchColumn();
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
            try {
                $this->pdo->rollBack();
            } catch (PDOException) {
                // the connection broke, and the server rolled back itself: the first error says why
            }
            throw $e;
        }
    }
}
