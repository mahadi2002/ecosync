<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Simulation\PlaceClock;
use App\Services\SpaceScope;
use PDO;

/**
 * SQL for the alerts table (FR-14) and the one query per condition that AlertService scans. CR-002: list() and
 * markRead() keep to $scope: an alert belongs to its device's Space; one without a device (an API down, a room
 * sensor silent) to the building operator. The scans run with no scope.
 */
class AlertRepository
{
    /** groups() of read alerts looks this many alerts back. */
    private const HISTORY = 20000;

    private readonly SpaceScope $scope;

    /** @param PlaceClock|null $clock the queries of a scan() keep to the places on this clock (CR-007); null: every place */
    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null, private readonly ?PlaceClock $clock = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
    }

    /** The WHERE condition for a scan: rooms z of the places on this clock. */
    private function onClock(string $siteColumn = 'z.site_id'): string
    {
        return $this->clock?->places($siteColumn) ?? '1 = 1';
    }

    /** The WHERE condition for alerts a (with d = its device, z = the device's zone) in the scope. */
    private function inScope(): string
    {
        return '(' . $this->scope->sql('z.site_id') . ($this->scope->isOperator() ? ' OR a.device_id IS NULL' : '') . ')';
    }

    /**
     * Every device that is ON, with what the three device conditions need, in one query:
     * its latest reading and the latest occupancy of its zone at or before $simTime (the
     * same rule the dashboard uses; no row means empty) and when it last switched on and what did it, from the
     * newest device_state_log row that has a sim_time (or $dayStart if there is none). A raised setpoint is logged
     * as ON to ON: that is not a switch.
     *
     * On the real clock (CR-007) a room nobody ever reported on is not "empty": homes without sensors would get such
     * alerts day and night. And nothing counts as on for longer than that clock has been running.
     *
     * @return list<array{id: int, name: string, category: string, rated_watt: int, safety_critical: bool, zone_name: string, empty_for_hour: bool, watts: ?float, on_since: string, switched_by: ?string}>
     */
    public function devicesOn(string $simTime, string $dayStart): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.zone_id, d.name, d.category, d.rated_watt, d.safety_critical, z.name AS zone_name,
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
                    COALESCE(sw.sim_time, ?) AS on_since, sw.source AS switched_by
             FROM devices d JOIN zones z ON z.id = d.zone_id
             LEFT JOIN device_state_log sw ON sw.id = (
                 SELECT l.id FROM device_state_log l
                 WHERE l.device_id = d.id AND l.from_state <> l.to_state AND l.sim_time <= ?
                 ORDER BY l.sim_time DESC, l.id DESC LIMIT 1)
             WHERE d.state = 'ON' AND " . $this->onClock() . '
             ORDER BY d.id'
        );
        $stmt->execute([$simTime, $simTime, $simTime, $simTime, $simTime, $dayStart, $simTime]);
        $real = $this->clock?->isReal() ?? false;
        $known = $real ? array_fill_keys($this->pdo->query('SELECT DISTINCT zone_id FROM occupancy_log')->fetchAll(PDO::FETCH_COLUMN), true) : [];
        $started = $real ? (string) $this->pdo->query('SELECT started_at FROM sim_state WHERE id = ' . PlaceClock::REAL)->fetchColumn() : '';
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                'id' => (int) $r['id'],
                'name' => (string) $r['name'],
                'category' => (string) $r['category'],
                'rated_watt' => (int) $r['rated_watt'],
                'safety_critical' => (int) $r['safety_critical'] === 1,
                'zone_name' => (string) $r['zone_name'],
                // SCRUM-91: empty for the whole last hour (not in use then, and no check-in since)
                'empty_for_hour' => (int) $r['occupied'] === 0 && (int) $r['used_last_hour'] === 0 && (!$real || isset($known[(int) $r['zone_id']])),
                'watts' => $r['watts'] === null ? null : (float) $r['watts'],
                'on_since' => max((string) $r['on_since'], $started),
                'switched_by' => $r['switched_by'] === null ? null : (string) $r['switched_by'],
            ];
        }
        return $rows;
    }

    /** @return list<string> sources whose last fetch failed. They are nobody's place, so only the building's clock reports them. */
    public function failedSources(): array
    {
        if ($this->clock?->isReal() ?? false) {
            return [];
        }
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

    /**
     * When each device last got a LONG_RUNTIME alert in the day before $simTime, or an EMPTY_ZONE alert since its room
     * was last used; read or not. Only alerts of the places on this clock. An alert from before a reset of the simulated day does not count: after it came one
     * with a later time than now.
     *
     * @return array<string, array<int, string>> type => device id => simulated time
     */
    public function lastTold(string $simTime): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.type, t.device_id, t.at FROM (
             SELECT type, device_id, MAX(sim_time) AS at FROM alerts
             WHERE type IN ('LONG_RUNTIME', 'EMPTY_ZONE') AND device_id IS NOT NULL
               AND sim_time <= ? AND (type = 'EMPTY_ZONE' OR sim_time > ? - INTERVAL 1 DAY)
               AND id > COALESCE((SELECT MAX(recent.id) FROM (SELECT id, sim_time, device_id, type FROM alerts ORDER BY id DESC LIMIT 5000) recent
                                  LEFT JOIN devices rd ON rd.id = recent.device_id LEFT JOIN zones rz ON rz.id = rd.zone_id
                                  WHERE recent.sim_time > ? AND " . ($this->clock === null ? '1 = 1'
                    : ($this->clock->isReal() ? $this->onClock('rz.site_id') : '(recent.device_id IS NULL OR ' . $this->onClock('rz.site_id') . ')')) . "), 0)
             GROUP BY type, device_id) t JOIN devices d ON d.id = t.device_id JOIN zones z ON z.id = d.zone_id
             WHERE d.state = 'ON' AND " . $this->onClock() . " AND (t.type = 'LONG_RUNTIME' OR NOT EXISTS (
                 SELECT 1 FROM occupancy_log o
                 WHERE o.zone_id = d.zone_id AND o.occupied = 1 AND o.sim_time > t.at AND o.sim_time <= ?))"
        );
        $stmt->execute([$simTime, $simTime, $simTime, $simTime]);
        $told = [];
        foreach ($stmt->fetchAll() as $r) {
            $told[(string) $r['type']][(int) $r['device_id']] = (string) $r['at'];
        }
        return $told;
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
     * hour do not count. $hour: only that hour of the day, which is all a scan needs. Empty when there is no earlier day (a single simulated day has none).
     *
     * @return array<int, array<int, float>> device id => hour (0-23) => watts
     */
    public function hourlyBaseline(string $dayStart, ?int $hour = null): array
    {
        $hours = [];
        for ($back = 1; $hour !== null && $back <= 7; $back++) {
            $at = date('Y-m-d ', strtotime("$dayStart -$back days")) . sprintf('%02d', $hour);
            $hours[] = "sim_time BETWEEN '$at:00:00' AND '$at:59:59'";
        }
        $stmt = $this->pdo->prepare(
            'SELECT device_id, HOUR(sim_time) AS h, DATE(sim_time) AS d, AVG(watts) AS w
             FROM energy_readings
             WHERE sim_time >= ? - INTERVAL 7 DAY AND sim_time < ?' . ($hours === [] ? '' : ' AND (' . implode(' OR ', $hours) . ')')
            . ($this->clock === null ? '' : " AND device_id IN (SELECT d.id FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.state = 'ON' AND " . $this->onClock() . ')') . '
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
     * Sensors that reported once but not since $since (CR-001): devices and zones. On the real clock next to a simulated
     * building only devices: an alert about a room belongs to no device, so it would show to UIU's owner and not to the room's.
     *
     * @return list<array{device_id: ?int, name: string, kind: string, seen: string}>
     */
    public function silentSensors(string $since): array
    {
        $rows = $this->pdo->prepare(
            "SELECT id AS device_id, name, 'device' AS kind, sensor_seen_at AS seen FROM devices
              WHERE sensor_seen_at IS NOT NULL AND sensor_seen_at < ? AND zone_id IN (SELECT z.id FROM zones z WHERE " . $this->onClock() . ")
             UNION ALL
             SELECT NULL, name, 'zone', sensor_seen_at FROM zones
              WHERE sensor_seen_at IS NOT NULL AND sensor_seen_at < ? AND " . ($this->clock?->isReal() ?? false ? '1 = 0' : '1 = 1') . '
             ORDER BY name'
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

    /**
     * Newest first, each with its place (site_created_by, is_default_site).
     *
     * @param array{type: string, zone_id: ?int, before: ?int}|null $group one group of groups(), older than alert $before
     * @return list<array<string, mixed>>
     */
    public function list(int $limit, bool $unreadOnly, ?array $group = null): array
    {
        $inGroup = $group === null ? '' : ' AND a.type = :type AND z.id <=> :zone AND a.id < :before AND ' . self::NOT_WAITING;
        $stmt = $this->pdo->prepare(
            'SELECT a.id, a.device_id, d.name AS device_name, a.type, a.severity, a.message,
                    a.is_read, a.sim_time, a.created_at,
                    a.action_status, a.deadline, a.keep_until, u.full_name AS answered_by,
                    s.created_by AS site_created_by, z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default_site
             FROM alerts a LEFT JOIN devices d ON d.id = a.device_id
             LEFT JOIN zones z ON z.id = d.zone_id LEFT JOIN sites s ON s.id = z.site_id
             LEFT JOIN users u ON u.id = a.answered_by
             WHERE (:unread = 0 OR a.is_read = 0) AND ' . $this->inScope() . $inGroup . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('unread', (int) $unreadOnly, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        if ($group !== null) {
            $stmt->bindValue('type', $group['type']);
            $stmt->bindValue('zone', $group['zone_id'], $group['zone_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue('before', $group['before'] ?? PHP_INT_MAX, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** A question that still waits for an answer is on the after-hours list, so not among the other alerts. */
    private const NOT_WAITING = "NOT (a.type = 'AFTER_HOURS' AND a.action_status <=> 'PENDING')";

    /**
     * The alerts in scope grouped by type and room (D-08), the group with the newest alert first. Unread ones only, or
     * those among the newest HISTORY alerts of the system: older read ones are not worth the time on every load.
     *
     * @return list<array{type: string, zone_id: ?int, room: ?string, site: ?string, alerts: int, unread: int, devices: int, severity: string, latest_id: int, message: string, sim_time: ?string, created_at: string}>
     */
    public function groups(bool $unreadOnly): array
    {
        $which = $unreadOnly ? 'a.is_read = 0' : 'a.id > (SELECT GREATEST(COALESCE(MAX(id), 0), ' . self::HISTORY . ') FROM alerts) - ' . self::HISTORY;
        $rows = $this->pdo->query(
            "SELECT g.*, newest.message, newest.sim_time, newest.created_at
             FROM (SELECT a.type, z.id AS zone_id, z.name AS room, s.name AS site, COUNT(*) AS alerts, SUM(a.is_read = 0) AS unread,
                          COUNT(DISTINCT a.device_id) AS devices, MAX(a.severity + 0) AS worst, MAX(a.id) AS latest_id
                   FROM alerts a LEFT JOIN devices d ON d.id = a.device_id
                   LEFT JOIN zones z ON z.id = d.zone_id LEFT JOIN sites s ON s.id = z.site_id
                   WHERE $which AND " . self::NOT_WAITING . ' AND ' . $this->inScope() . '
                   GROUP BY a.type, z.id, z.name, s.name) g
             JOIN alerts newest ON newest.id = g.latest_id
             ORDER BY g.latest_id DESC'
        )->fetchAll();
        return array_map(static fn (array $r): array => [
            'type' => (string) $r['type'],
            'zone_id' => $r['zone_id'] === null ? null : (int) $r['zone_id'],
            'room' => $r['room'] === null ? null : (string) $r['room'],
            'site' => $r['site'] === null ? null : (string) $r['site'],
            'alerts' => (int) $r['alerts'],
            'unread' => (int) $r['unread'],
            'devices' => (int) $r['devices'],
            'severity' => ['INFO', 'WARNING', 'CRITICAL'][(int) $r['worst'] - 1], // the order of the ENUM
            'latest_id' => (int) $r['latest_id'],
            'message' => (string) $r['message'],
            'sim_time' => $r['sim_time'] === null ? null : (string) $r['sim_time'],
            'created_at' => (string) $r['created_at'],
        ], $rows);
    }

    /**
     * Marks one group (a type in a room; null: alerts that belong to no room) as read, up to the newest alert the
     * person saw. CRITICAL ones only when $includeCritical.
     */
    public function markGroupRead(string $type, ?int $zoneId, int $upTo, bool $includeCritical = true): int
    {
        $stmt = $this->pdo->prepare(
            'UPDATE alerts a LEFT JOIN devices d ON d.id = a.device_id LEFT JOIN zones z ON z.id = d.zone_id
             SET a.is_read = 1 WHERE a.is_read = 0 AND a.type = ? AND z.id <=> ? AND a.id <= ? AND ' . $this->inScope()
            . ($includeCritical ? '' : " AND a.severity <> 'CRITICAL'")
        );
        $stmt->execute([$type, $zoneId, $upTo]);
        return $stmt->rowCount();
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
