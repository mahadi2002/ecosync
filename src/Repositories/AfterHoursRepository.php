<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Simulation\PlaceClock;
use App\Database;
use PDO;

/** SCRUM-122: site_hours, devices.auto_off_after_hours and the answers on AFTER_HOURS alerts. */
final class AfterHoursRepository
{
    private const DEVICE_COLUMNS =
        'd.id, d.name, d.category, d.state, d.safety_critical, d.auto_off_after_hours, d.override_until, z.site_id';

    private readonly PDO $pdo;

    public function __construct(?PDO $pdo = null, private readonly ?PlaceClock $clock = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /** @return array<int, array{work_start: string, work_end: string, more_times: string, work_days: string, grace_minutes: int}> by site id */
    public function siteHours(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT site_id, work_start, work_end, more_times, work_days, grace_minutes FROM site_hours')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']] = [
                'work_start' => (string) $r['work_start'],
                'work_end' => (string) $r['work_end'],
                'more_times' => (string) $r['more_times'],
                'work_days' => (string) $r['work_days'],
                'grace_minutes' => (int) $r['grace_minutes'],
            ];
        }
        return $out;
    }

    /** @return array<int, true> the ids of the homes and flats */
    public function homes(): array
    {
        return array_fill_keys(array_map('intval', $this->pdo->query("SELECT id FROM sites WHERE type IN ('HOME', 'FLAT')")->fetchAll(PDO::FETCH_COLUMN)), true);
    }

    /** @param list<string> $days */
    public function saveSiteHours(int $siteId, string $start, string $end, array $days, int $graceMinutes, string $moreTimes = ''): void
    {
        $this->pdo->prepare(
            'INSERT INTO site_hours (site_id, work_start, work_end, work_days, grace_minutes, more_times) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE work_start = VALUES(work_start), work_end = VALUES(work_end),
                                     work_days = VALUES(work_days), grace_minutes = VALUES(grace_minutes),
                                     more_times = VALUES(more_times)'
        )->execute([$siteId, $start, $end, implode(',', $days), $graceMinutes, $moreTimes]);
    }

    /** CR-007: a pass of the clock looks only at the places that follow it. */
    private function onClock(): string
    {
        return $this->clock?->places('z.site_id') ?? '1 = 1';
    }

    /** @return list<array{id: int, name: string, category: string, state: string, safety_critical: int, auto_off_after_hours: int, override_until: ?string, site_id: ?int}> */
    public function devicesOn(): array
    {
        $rows = $this->pdo->query(
            'SELECT ' . self::DEVICE_COLUMNS . " FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.state = 'ON' AND " . $this->onClock() . ' ORDER BY d.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(self::device(...), $rows);
    }

    /**
     * A site's devices, for the auto-off marks on the Zones page.
     *
     * @return list<array{id: int, name: string, zone: string, category: string, safety_critical: bool, auto_off_after_hours: bool}>
     */
    public function siteDevices(int $siteId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.name, z.name AS zone, d.category, d.safety_critical, d.auto_off_after_hours
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? ORDER BY z.name, d.name'
        );
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'zone' => (string) $r['zone'],
            'category' => (string) $r['category'],
            'safety_critical' => (bool) $r['safety_critical'],
            'auto_off_after_hours' => (bool) $r['auto_off_after_hours'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array{id: int, name: string, safety_critical: bool, site_id: ?int, created_by: ?int, is_default: bool}|null */
    public function deviceAccess(int $deviceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.name, d.safety_critical, z.site_id, s.created_by,
                    z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM devices d JOIN zones z ON z.id = d.zone_id LEFT JOIN sites s ON s.id = z.site_id WHERE d.id = ?'
        );
        $stmt->execute([$deviceId]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        return [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'safety_critical' => (bool) $r['safety_critical'],
            'site_id' => $r['site_id'] !== null ? (int) $r['site_id'] : null,
            'created_by' => $r['created_by'] !== null ? (int) $r['created_by'] : null,
            'is_default' => (int) $r['is_default'] === 1,
        ];
    }

    public function setAutoOff(int $deviceId, bool $autoOff): void
    {
        $this->pdo->prepare('UPDATE devices SET auto_off_after_hours = ? WHERE id = ?')->execute([(int) $autoOff, $deviceId]);
    }

    /**
     * Unanswered AFTER_HOURS alerts with their device as it is now.
     *
     * @return list<array{alert_id: int, deadline: ?string, device: array{id: int, name: string, category: string, state: string, safety_critical: int, auto_off_after_hours: int, override_until: ?string, site_id: ?int}}>
     */
    public function pending(): array
    {
        $rows = $this->pdo->query(
            'SELECT a.id AS alert_id, a.deadline, ' . self::DEVICE_COLUMNS . "
             FROM alerts a JOIN devices d ON d.id = a.device_id JOIN zones z ON z.id = d.zone_id
             WHERE a.type = 'AFTER_HOURS' AND a.action_status = 'PENDING' AND " . $this->onClock() . ' ORDER BY a.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'alert_id' => (int) $r['alert_id'],
            'deadline' => $r['deadline'] !== null ? (string) $r['deadline'] : null,
            'device' => self::device($r),
        ], $rows);
    }

    /** The unanswered questions about devices in $ownerId's own Spaces (CR-002): add conditions, then bind [$ownerId, ...]. */
    private const MINE_PENDING =
        "FROM alerts a JOIN devices d ON d.id = a.device_id JOIN zones z ON z.id = d.zone_id
              JOIN sites s ON s.id = z.site_id LEFT JOIN units u ON u.id = z.unit_id LEFT JOIN floors f ON f.id = u.floor_id
         WHERE a.type = 'AFTER_HOURS' AND a.action_status = 'PENDING' AND s.created_by = ? AND s.parked_for IS NULL";

    /** @return array{0: string, 1: list<int>} the conditions for one floor or one room, up to a question id, and their values */
    private static function place(?int $floorId, ?int $zoneId, ?int $upTo): array
    {
        $sql = '';
        $values = [];
        foreach (['u.floor_id = ?' => $floorId, 'z.id = ?' => $zoneId, 'a.id <= ?' => $upTo] as $condition => $value) {
            if ($value !== null) {
                $sql .= " AND $condition";
                $values[] = $value;
            }
        }
        return [$sql, $values];
    }

    /** The site of a floor or a room in one of $ownerId's own Spaces, or null. */
    public function ownedSite(int $ownerId, ?int $floorId, ?int $zoneId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id FROM ' . ($floorId !== null ? 'floors' : 'zones') . ' p JOIN sites s ON s.id = p.site_id
             WHERE p.id = ? AND s.created_by = ? AND s.parked_for IS NULL'
        );
        $stmt->execute([$floorId ?? $zoneId, $ownerId]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** @return list<array{alert_id: int, device_id: int, device: string, room: string, safety_critical: bool}> */
    public function pendingIn(int $ownerId, ?int $floorId, ?int $zoneId, ?int $upTo): array
    {
        [$place, $values] = self::place($floorId, $zoneId, $upTo);
        $stmt = $this->pdo->prepare('SELECT a.id, d.id AS device_id, d.name AS device, z.name AS room, d.safety_critical '
            . self::MINE_PENDING . $place . ' ORDER BY a.id');
        $stmt->execute([$ownerId, ...$values]);
        return array_map(static fn (array $r): array => [
            'alert_id' => (int) $r['id'],
            'device_id' => (int) $r['device_id'],
            'device' => (string) $r['device'],
            'room' => (string) $r['room'],
            'safety_critical' => (int) $r['safety_critical'] === 1,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Keeps every waiting device of one floor or one room on until $keepUntil, in one statement. How many. */
    public function keepOnTogether(int $ownerId, ?int $floorId, ?int $zoneId, ?int $upTo, string $keepUntil): int
    {
        [$place, $values] = self::place($floorId, $zoneId, $upTo);
        $stmt = $this->pdo->prepare(
            "UPDATE alerts SET action_status = 'KEPT_ON', keep_until = ?, answered_by = ?, answered_at = NOW(), is_read = 1
             WHERE action_status = 'PENDING' AND id IN (SELECT id FROM (SELECT a.id " . self::MINE_PENDING . $place . ') mine)'
        );
        $stmt->execute([$keepUntil, $ownerId, $ownerId, ...$values]);
        return $stmt->rowCount();
    }

    /**
     * The unanswered alerts for the banner, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function pendingForDisplay(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.device_id, d.name AS device, z.id AS zone_id, z.name AS zone, s.id AS site_id, s.name AS site, f.id AS floor_id,
                    COALESCE(f.label, z.floor) AS floor, f.sort_order, a.message, a.sim_time, a.deadline, d.auto_off_after_hours, d.safety_critical '
            . self::MINE_PENDING . ' ORDER BY a.id DESC'
        );
        $stmt->execute([$ownerId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'device_id' => (int) $r['device_id'],
            'device' => (string) $r['device'],
            'zone_id' => (int) $r['zone_id'],
            'zone' => (string) $r['zone'],
            'floor_id' => $r['floor_id'] !== null ? (int) $r['floor_id'] : null,
            'floor' => (string) $r['floor'],
            'floor_order' => (int) $r['sort_order'],
            'site' => (string) $r['site'],
            'site_id' => (int) $r['site_id'],
            'message' => (string) $r['message'],
            'sim_time' => $r['sim_time'] !== null ? (string) $r['sim_time'] : null,
            'deadline' => $r['deadline'] !== null ? (string) $r['deadline'] : null,
            'auto_off' => (bool) $r['auto_off_after_hours'],
            'safety_critical' => (int) $r['safety_critical'] === 1,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<int> devices someone chose to keep on until after $now */
    public function keptOn(string $now): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT device_id FROM alerts WHERE type = 'AFTER_HOURS' AND action_status = 'KEPT_ON' AND keep_until > ?"
        );
        $stmt->execute([$now]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * One after-hours pass at a time: two dashboards ticking together must not both raise an alert
     * for the same device (SCRUM-122). False when another pass holds the lock; it is not waited for.
     */
    public function tryLock(): bool
    {
        return (int) $this->pdo->query("SELECT GET_LOCK(CONCAT('ecosync_after_hours_', MD5(DATABASE())), 0)")->fetchColumn() === 1;
    }

    public function unlock(): void
    {
        $this->pdo->query("SELECT RELEASE_LOCK(CONCAT('ecosync_after_hours_', MD5(DATABASE())))");
    }

    /** Sets the switch-off time of a pending alert that has none (its device was marked after the alert came). */
    public function setDeadline(int $alertId, string $deadline): void
    {
        $this->pdo->prepare("UPDATE alerts SET deadline = ? WHERE id = ? AND action_status = 'PENDING' AND deadline IS NULL")
            ->execute([$deadline, $alertId]);
    }

    public function insertPending(int $deviceId, string $message, string $simTime, ?string $deadline): void
    {
        $this->pdo->prepare(
            "INSERT INTO alerts (device_id, type, severity, message, sim_time, action_status, deadline)
             VALUES (?, 'AFTER_HOURS', 'INFO', ?, ?, 'PENDING', ?)"
        )->execute([$deviceId, $message, $simTime, $deadline]);
    }

    /** @return array{id: int, device_id: ?int, type: string, action_status: ?string}|null */
    public function findAlert(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, device_id, type, action_status FROM alerts WHERE id = ?');
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($r)) {
            return null;
        }
        return [
            'id' => (int) $r['id'],
            'device_id' => $r['device_id'] !== null ? (int) $r['device_id'] : null,
            'type' => (string) $r['type'],
            'action_status' => $r['action_status'] !== null ? (string) $r['action_status'] : null,
        ];
    }

    /**
     * Closes a PENDING alert. False when it is not pending any more (answered meanwhile).
     * An answer by a person also marks it read, and so does RESOLVED: nothing is left to do.
     */
    public function close(int $alertId, string $status, ?int $answeredBy = null, ?string $keepUntil = null): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE alerts SET action_status = ?, keep_until = ?, answered_by = ?,
                    answered_at = IF(? IS NULL, answered_at, NOW()), is_read = IF(? IS NULL AND ? <> 'RESOLVED', is_read, 1)
             WHERE id = ? AND action_status = 'PENDING'"
        );
        $stmt->execute([$status, $keepUntil, $answeredBy, $answeredBy, $answeredBy, $status, $alertId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Puts an alert that close() claimed as $closedAs back to PENDING, when the switch that was to follow
     * was refused, so it can be answered again (SCRUM-122).
     */
    public function reopen(int $alertId, string $closedAs): void
    {
        $this->pdo->prepare(
            "UPDATE alerts SET action_status = 'PENDING', keep_until = NULL, answered_by = NULL, answered_at = NULL
             WHERE id = ? AND action_status = ?"
        )->execute([$alertId, $closedAs]);
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, name: string, category: string, state: string, safety_critical: int, auto_off_after_hours: int, override_until: ?string, site_id: ?int}
     */
    private static function device(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'category' => (string) $r['category'],
            'state' => (string) $r['state'],
            'safety_critical' => (int) $r['safety_critical'],
            'auto_off_after_hours' => (int) $r['auto_off_after_hours'],
            'override_until' => $r['override_until'] !== null ? (string) $r['override_until'] : null,
            'site_id' => $r['site_id'] !== null ? (int) $r['site_id'] : null,
        ];
    }
}
