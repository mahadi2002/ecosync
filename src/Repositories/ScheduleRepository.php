<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Schedules\TimePeriods;
use App\Simulation\PlaceClock;
use PDO;

/** device_schedules (SCRUM-121): at most one schedule per device. */
final class ScheduleRepository
{
    private const LIST_SQL =
        'SELECT s.id, s.device_id, s.days, s.on_at, s.off_at, s.more_times, s.enabled, s.created_by, s.updated_at,
                d.name AS device_name, d.category, d.state, d.safety_critical,
                z.id AS zone_id, z.name AS zone_name, z.site_id, si.name AS site_name
         FROM device_schedules s
         JOIN devices d ON d.id = s.device_id
         JOIN zones z ON z.id = d.zone_id
         LEFT JOIN sites si ON si.id = z.site_id';

    private readonly PDO $pdo;

    /** @param PlaceClock|null $clock the schedules the runner works through keep to the places on this clock (CR-007); null: every place */
    public function __construct(?PDO $pdo = null, private readonly ?PlaceClock $clock = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /**
     * Enabled schedules with what the runner needs of their device.
     *
     * @return list<array{id: int, device_id: int, days: list<string>, on_at: string, off_at: string, more_times: list<array{string, string, list<string>}>,
     *     handled_until: ?string, name: string, category: string, safety_critical: int, state: string, override_until: ?string}>
     */
    public function enabledWithDevices(): array
    {
        $rows = $this->pdo->query(
            'SELECT s.id, s.device_id, s.days, s.on_at, s.off_at, s.more_times, s.handled_until,
                    d.name, d.category, d.safety_critical, d.state, d.override_until
             FROM device_schedules s JOIN devices d ON d.id = s.device_id
             JOIN zones z ON z.id = d.zone_id JOIN sites si ON si.id = z.site_id
             WHERE s.enabled = 1 AND si.parked_for IS NULL AND ' . ($this->clock?->places('z.site_id') ?? '1 = 1') . ' ORDER BY s.device_id'
        )->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id' => (int) $r['id'],
                'device_id' => (int) $r['device_id'],
                'days' => self::days((string) $r['days']),
                'on_at' => (string) $r['on_at'],
                'off_at' => (string) $r['off_at'],
                'more_times' => TimePeriods::parse((string) $r['more_times']),
                'handled_until' => $r['handled_until'] !== null ? (string) $r['handled_until'] : null,
                'name' => (string) $r['name'],
                'category' => (string) $r['category'],
                'safety_critical' => (int) $r['safety_critical'],
                'state' => (string) $r['state'],
                'override_until' => $r['override_until'] !== null ? (string) $r['override_until'] : null,
            ];
        }
        return $out;
    }

    /**
     * Every schedule, or one site's, with the device, room and site names.
     *
     * @return list<array<string, mixed>>
     */
    public function all(?int $siteId = null): array
    {
        if ($siteId === null) {
            $rows = $this->pdo->query(self::LIST_SQL . ' ORDER BY z.site_id, z.name, d.name')->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $this->pdo->prepare(self::LIST_SQL . ' WHERE z.site_id = ? ORDER BY z.name, d.name');
            $stmt->execute([$siteId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return array_map(self::row(...), $rows);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::LIST_SQL . ' WHERE s.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::row($row) : null;
    }

    /** @return array<string, mixed>|null */
    public function findByDevice(int $deviceId): ?array
    {
        $stmt = $this->pdo->prepare(self::LIST_SQL . ' WHERE s.device_id = ?');
        $stmt->execute([$deviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::row($row) : null;
    }

    /**
     * The device a schedule is for, with its site's creator, for the permission check.
     *
     * @return array{id: int, name: string, safety_critical: bool, site_id: ?int, created_by: ?int}|null
     */
    public function deviceAccess(int $deviceId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.name, d.safety_critical, z.site_id, si.created_by
             FROM devices d JOIN zones z ON z.id = d.zone_id LEFT JOIN sites si ON si.id = z.site_id
             WHERE d.id = ?'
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
        ];
    }

    /**
     * Creates the device's schedule or replaces it (one per device). Returns the schedule id.
     * Windows that ended before now (on the clock of the device's place) count as handled: saving a schedule never
     * switches a device off for a window that was over before the schedule existed.
     *
     * @param list<string> $days
     * @param list<array{string, string, list<string>}> $more further times, each with its days
     */
    public function save(int $deviceId, array $days, string $onAt, string $offAt, bool $enabled, ?int $userId, array $more = []): int
    {
        $this->pdo->prepare(
            'INSERT INTO device_schedules (device_id, days, on_at, off_at, more_times, enabled, created_by, handled_until)
             VALUES (?, ?, ?, ?, ?, ?, ?, COALESCE(?, NOW()))
             ON DUPLICATE KEY UPDATE days = VALUES(days), on_at = VALUES(on_at), off_at = VALUES(off_at), more_times = VALUES(more_times),
                                     enabled = VALUES(enabled), handled_until = VALUES(handled_until),
                                     id = LAST_INSERT_ID(id)'
        )->execute([$deviceId, implode(',', $days), $onAt, $offAt, TimePeriods::store($more), (int) $enabled, $userId, (new ClockRepository($this->pdo))->ofDevice($deviceId)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** A hand switch made before the schedule was saved holds the device no longer than $until (the clock of its place). */
    public function endManualHourAt(int $deviceId, string $until): void
    {
        $this->pdo->prepare('UPDATE devices SET override_until = ? WHERE id = ? AND override_until > ?')->execute([$until, $deviceId, $until]);
    }

    /** The windows that ended up to $end (simulated time) are done: the runner does not look at them again. */
    public function markHandled(int $id, string $end): void
    {
        $this->pdo->prepare('UPDATE device_schedules SET handled_until = ? WHERE id = ? AND (handled_until IS NULL OR handled_until < ?)')
            ->execute([$end, $id, $end]);
    }

    /** Simulated time (Y-m-d H:i:s) of the device's latest logged state change, or null. */
    public function lastChangeAt(int $deviceId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT MAX(sim_time) FROM device_state_log WHERE device_id = ? AND ' . DeviceStateRepository::A_CHANGE_SQL);
        $stmt->execute([$deviceId]);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? null : (string) $value;
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM device_schedules WHERE id = ?')->execute([$id]);
    }

    /** @return list<string> MON..SUN in week order */
    private static function days(string $set): array
    {
        $chosen = $set === '' ? [] : explode(',', $set);
        return array_values(array_filter(
            \App\Schedules\ScheduleWindow::DAYS,
            static fn (string $d): bool => in_array($d, $chosen, true)
        ));
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private static function row(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'device_id' => (int) $r['device_id'],
            'device' => (string) $r['device_name'],
            'category' => (string) $r['category'],
            'state' => (string) $r['state'],
            'safety_critical' => (bool) $r['safety_critical'],
            'zone_id' => (int) $r['zone_id'],
            'zone' => (string) $r['zone_name'],
            'site_id' => $r['site_id'] !== null ? (int) $r['site_id'] : null,
            'site' => $r['site_name'] !== null ? (string) $r['site_name'] : null,
            'days' => self::days((string) $r['days']),
            'on_at' => (string) $r['on_at'],
            'off_at' => (string) $r['off_at'],
            'more' => TimePeriods::output(TimePeriods::parse((string) $r['more_times']), 'on_at', 'off_at'),
            'enabled' => (bool) $r['enabled'],
            'created_by' => $r['created_by'] !== null ? (int) $r['created_by'] : null,
            'updated_at' => (string) $r['updated_at'],
        ];
    }
}
