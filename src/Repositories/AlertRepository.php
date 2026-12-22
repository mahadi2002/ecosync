<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\SpaceScope;
use PDO;

/**
 * SQL for the alerts table (FR-14) and the one query per condition that AlertService scans. CR-002: list() and
 * markRead() keep to $scope: an alert belongs to its device's Space; one without a device (an API down, a room
 * sensor silent) to the building operator. The scans run with no scope.
 */
class AlertRepository
{
    private readonly SpaceScope $scope;

    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
    }

    /** The WHERE condition for alerts a (with d = its device, z = the device's zone) in the scope. */
    private function inScope(): string
    {
        return '(' . $this->scope->sql('z.site_id') . ($this->scope->isOperator() ? ' OR a.device_id IS NULL' : '') . ')';
    }

    /**
     * Every device that is ON, with what the three device conditions need, in one query:
     * its latest reading and the latest occupancy of its zone at or before $simTime (the
     * same rule the dashboard uses; no row means empty) and when it last switched, from the
     * newest device_state_log row that has a sim_time (or $dayStart if there is none).
     *
     * @return list<array{id: int, name: string, rated_watt: int, safety_critical: bool, zone_name: string, occupied: int, watts: ?float, on_since: string}>
     */
    public function devicesOn(string $simTime, string $dayStart): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.name, d.category, d.rated_watt, d.safety_critical, z.name AS zone_name,
                    COALESCE((SELECT o.occupied FROM occupancy_log o
                              WHERE o.zone_id = d.zone_id AND o.sim_time <= ?
                              ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0) AS occupied,
                    COALESCE((SELECT o.occupied FROM occupancy_log o
                              WHERE o.zone_id = d.zone_id AND o.sim_time <= ? - INTERVAL 60 MINUTE
                              ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0)
                    + (SELECT COUNT(*) FROM occupancy_log o
                       WHERE o.zone_id = d.zone_id AND o.occupied = 1
                         AND o.sim_time > ? - INTERVAL 60 MINUTE AND o.sim_time <= ?) AS used_last_hour,
                    (SELECT r.watts FROM energy_readings r
                     WHERE r.device_id = d.id AND r.sim_time <= ?
                     ORDER BY r.sim_time DESC, r.id DESC LIMIT 1) AS watts,
                    COALESCE((SELECT l.sim_time FROM device_state_log l
                              WHERE l.device_id = d.id AND l.sim_time IS NOT NULL AND l.sim_time <= ?
                              ORDER BY l.sim_time DESC, l.id DESC LIMIT 1), ?) AS on_since
             FROM devices d JOIN zones z ON z.id = d.zone_id
             WHERE d.state = 'ON'
             ORDER BY d.id"
        );
        $stmt->execute([$simTime, $simTime, $simTime, $simTime, $simTime, $simTime, $dayStart]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'category' => (string) $r['category'],
                'rated_watt' => (int) $r['rated_watt'],
                'safety_critical' => (int) $r['safety_critical'] === 1,
                'zone_name' => (string) $r['zone_name'],
                'occupied' => (int) $r['occupied'],
                // SCRUM-91: empty for the whole last hour (not in use then, and no check-in since)
                'empty_for_hour' => (int) $r['occupied'] === 0 && (int) $r['used_last_hour'] === 0,
                'watts' => $r['watts'] === null ? null : (float) $r['watts'],
                'on_since' => (string) $r['on_since'],
            ];
        }
        return $rows;
    }

    /** @return list<string> sources whose last fetch failed */
    public function failedSources(): array
    {
        return $this->pdo->query('SELECT source FROM external_cache WHERE ok = 0 ORDER BY source')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return array<string, true> "TYPE|device id|message" of every unread alert; the message only counts for API_DOWN and SENSOR_SILENT */
    public function unreadKeys(): array
    {
        $keys = [];
        foreach ($this->pdo->query('SELECT type, device_id, message FROM alerts WHERE is_read = 0')->fetchAll() as $r) {
            $keys[self::key($r['type'], $r['device_id'] === null ? null : (int) $r['device_id'], (string) $r['message'])] = true;
        }
        return $keys;
    }

    /** Alerts about an external API are told apart by source (the message); device alerts by device. */
    public static function key(string $type, ?int $deviceId, string $message): string
    {
        return $type . '|' . ($deviceId ?? '') . '|' . (self::byMessage($type) ? $message : '');
    }

    /** API_DOWN names its source and SENSOR_SILENT its device or zone in the message, so those tell alerts apart. */
    private static function byMessage(string $type): bool
    {
        return $type === 'API_DOWN' || $type === 'SENSOR_SILENT';
    }

    /**
     * Adds the alert unless an unread one of the same type already exists for the device
     * (for API_DOWN: with the same message, which names the source). The check and the
     * insert are one statement, so two scans at once cannot both add it. True if added.
     */
    public function insertUnlessUnread(string $type, ?int $deviceId, string $severity, string $message, ?string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO alerts (device_id, type, severity, message, sim_time)
             SELECT ?, ?, ?, ?, ? FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM alerts
                               WHERE is_read = 0 AND type = ? AND device_id <=> ? AND (? = 0 OR message = ?))'
        );
        $stmt->execute([
            $deviceId, $type, $severity, $message, $simTime,
            $type, $deviceId, self::byMessage($type) ? 1 : 0, $message,
        ]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Usual watts per device per hour of day (SCRUM-91): the median, over the 7 days before $dayStart,
     * of each day's average for that hour. One query for every device; days with no reading for an
     * hour do not count. Empty when there is no earlier day (a single simulated day has none).
     *
     * @return array<int, array<int, float>> device id => hour (0-23) => watts
     */
    public function hourlyBaseline(string $dayStart): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT device_id, HOUR(sim_time) AS h, DATE(sim_time) AS d, AVG(watts) AS w
             FROM energy_readings
             WHERE sim_time >= ? - INTERVAL 7 DAY AND sim_time < ?
             GROUP BY device_id, DATE(sim_time), HOUR(sim_time)'
        );
        $stmt->execute([$dayStart, $dayStart]);
        $days = [];
        foreach ($stmt->fetchAll() as $r) {
            $days[(int) $r['device_id']][(int) $r['h']][] = (float) $r['w'];
        }
        $baseline = [];
        foreach ($days as $deviceId => $hours) {
            foreach ($hours as $hour => $values) {
                sort($values);
                $n = count($values);
                $baseline[$deviceId][$hour] = $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
            }
        }
        return $baseline;
    }

    /**
     * The latest $count readings of each device in the hour up to $simTime, newest first (SCRUM-91).
     *
     * @return array<int, list<float>> device id => watts
     */
    public function latestReadings(string $simTime, int $count): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT device_id, watts FROM (
                 SELECT device_id, watts,
                        ROW_NUMBER() OVER (PARTITION BY device_id ORDER BY sim_time DESC, id DESC) AS rn
                 FROM energy_readings WHERE sim_time <= ? AND sim_time > ? - INTERVAL 60 MINUTE
             ) recent WHERE rn <= ? ORDER BY device_id, rn'
        );
        $stmt->execute([$simTime, $simTime, $count]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['device_id']][] = (float) $r['watts'];
        }
        return $out;
    }

    /**
     * Adds the alert unless one of the same type already exists for the device on that simulated
     * day, read or not (SCRUM-91: one ANOMALY per device per day). True if added.
     */
    public function insertOncePerSimDay(string $type, int $deviceId, string $severity, string $message, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO alerts (device_id, type, severity, message, sim_time)
             SELECT ?, ?, ?, ?, ? FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM alerts
                               WHERE type = ? AND device_id = ? AND DATE(sim_time) = DATE(?))'
        );
        $stmt->execute([$deviceId, $type, $severity, $message, $simTime, $type, $deviceId, $simTime]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Adds the alert unless one of the same type already exists for the device today (read or not).
     * One statement, so two failures at once cannot both add it. True if added.
     */
    public function insertOncePerDay(string $type, int $deviceId, string $severity, string $message): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO alerts (device_id, type, severity, message)
             SELECT ?, ?, ?, ? FROM DUAL
             WHERE NOT EXISTS (SELECT 1 FROM alerts
                               WHERE type = ? AND device_id = ? AND DATE(created_at) = CURRENT_DATE())'
        );
        $stmt->execute([$deviceId, $type, $severity, $message, $type, $deviceId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Sensors that reported once but not since $since (CR-001): devices and zones.
     *
     * @return list<array{device_id: ?int, name: string, kind: string, seen: string}>
     */
    public function silentSensors(string $since): array
    {
        $rows = $this->pdo->prepare(
            "SELECT id AS device_id, name, 'device' AS kind, sensor_seen_at AS seen FROM devices
              WHERE sensor_seen_at IS NOT NULL AND sensor_seen_at < ?
             UNION ALL
             SELECT NULL, name, 'zone', sensor_seen_at FROM zones
              WHERE sensor_seen_at IS NOT NULL AND sensor_seen_at < ?
             ORDER BY name"
        );
        $rows->execute([$since, $since]);
        return array_map(static fn (array $r): array => [
            'device_id' => $r['device_id'] === null ? null : (int) $r['device_id'],
            'name' => (string) $r['name'],
            'kind' => (string) $r['kind'],
            'seen' => (string) $r['seen'],
        ], $rows->fetchAll());
    }

    public function deviceName(int $deviceId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT name FROM devices WHERE id = ?');
        $stmt->execute([$deviceId]);
        $name = $stmt->fetchColumn();
        return $name === false ? null : (string) $name;
    }

    /** @return list<array<string, mixed>> newest first, each with its place (site_created_by, is_default_site) */
    public function list(int $limit, bool $unreadOnly): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.device_id, d.name AS device_name, a.type, a.severity, a.message,
                    a.is_read, a.sim_time, a.created_at,
                    a.action_status, a.deadline, a.keep_until, u.full_name AS answered_by,
                    s.created_by AS site_created_by, z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default_site
             FROM alerts a LEFT JOIN devices d ON d.id = a.device_id
             LEFT JOIN zones z ON z.id = d.zone_id LEFT JOIN sites s ON s.id = z.site_id
             LEFT JOIN users u ON u.id = a.answered_by
             WHERE (? = 0 OR a.is_read = 0) AND ' . $this->inScope() . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, (int) $unreadOnly, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Marks unread alerts as read: the given ids, or every unread one when $ids is null;
     * CRITICAL ones only when $includeCritical.
     *
     * @param list<int>|null $ids
     * @return int how many changed
     */
    public function markRead(?array $ids, bool $includeCritical = true): int
    {
        $severity = $includeCritical ? '' : " AND a.severity <> 'CRITICAL'";
        $update = 'UPDATE alerts a LEFT JOIN devices d ON d.id = a.device_id LEFT JOIN zones z ON z.id = d.zone_id
                   SET a.is_read = 1 WHERE a.is_read = 0 AND ' . $this->inScope() . $severity;
        if ($ids === null) {
            return $this->pdo->exec($update) ?: 0;
        }
        if ($ids === []) {
            return 0;
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo->prepare($update . " AND a.id IN ($marks)");
        $stmt->execute($ids);
        return $stmt->rowCount();
    }
}
