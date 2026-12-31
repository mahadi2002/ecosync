<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use PDO;

/** SQL of the "ready by" requests (charge_jobs). */
final class ChargeJobRepository
{
    /** The kWh in the car: the minute readings since the request. The watts it charges with: the latest that were not 0, else the rated ones. */
    private const JOB_SQL =
        "SELECT j.id, j.device_id, j.target_kwh, j.started_at, j.ready_at, j.status, j.was_on, d.name AS device, d.state, d.override_until, d.safety_critical, z.site_id,
                s.power_cut_since IS NOT NULL AND NOT (d.safety_critical = 1 OR d.in_power_cut <=> 'KEEP') AS cut_off,
                COALESCE((SELECT SUM(r.watts) FROM energy_readings r WHERE r.device_id = d.id AND r.sim_time BETWEEN j.started_at AND LEAST(j.ready_at, ?)), 0) / 60000 AS delivered_kwh,
                COALESCE((SELECT r.watts FROM energy_readings r WHERE r.device_id = d.id AND r.sim_time BETWEEN j.started_at AND ? AND r.watts > 0
                          ORDER BY r.sim_time DESC, r.id DESC LIMIT 1), d.rated_watt) AS watts
         FROM charge_jobs j JOIN devices d ON d.id = j.device_id JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id ";

    /** @param PlaceClock|null $clock open() keeps to the places on this clock (CR-007); null: every place */
    public function __construct(private readonly PDO $pdo, private readonly ?PlaceClock $clock = null)
    {
    }

    /**
     * Active requests, and done ones whose car has not left yet.
     *
     * @return list<array{id: int, device_id: int, device: string, site_id: int, target_kwh: float, delivered_kwh: float, watts: float, started_at: string, ready_at: string, status: string, was_on: bool, state: string, override_until: ?string, safety_critical: bool, cut_off: bool}>
     */
    public function open(string $now): array
    {
        $stmt = $this->pdo->prepare(self::JOB_SQL . "WHERE j.status IN ('ACTIVE', 'DONE') AND " . ($this->clock?->places('z.site_id') ?? '1 = 1') . ' ORDER BY j.id');
        $stmt->execute([$now, $now]);
        return array_map(self::job(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * The newest request of a charger that was not cancelled.
     *
     * @return array{id: int, device_id: int, device: string, site_id: int, target_kwh: float, delivered_kwh: float, watts: float, started_at: string, ready_at: string, status: string, was_on: bool, state: string, override_until: ?string, safety_critical: bool, cut_off: bool}|null
     */
    public function latest(int $deviceId, string $now): ?array
    {
        $stmt = $this->pdo->prepare(self::JOB_SQL . "WHERE j.device_id = ? AND j.status <> 'CANCELLED' ORDER BY j.id DESC LIMIT 1");
        $stmt->execute([$now, $now, $deviceId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::job($row) : null;
    }

    /** @return list<array{id: int, name: string, room: string, site_id: int, rated_watt: int, state: string, created_by: ?int}> */
    public function chargers(SpaceScope $scope): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'room' => (string) $r['room'], 'site_id' => (int) $r['site_id'],
            'rated_watt' => (int) $r['rated_watt'], 'state' => (string) $r['state'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
        ], $this->pdo->query("SELECT d.id, d.name, z.name AS room, z.site_id, d.rated_watt, d.state, s.created_by FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id
            WHERE d.category = 'EV_CHARGER' AND " . $scope->sql('z.site_id') . ' ORDER BY d.id')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Replaces an open request of the same charger, and remembers how the charger was before the first of them. */
    public function add(int $deviceId, float $targetKwh, string $startedAt, string $readyAt, int $userId): void
    {
        $before = $this->pdo->prepare("SELECT was_on FROM charge_jobs WHERE device_id = ? AND status IN ('ACTIVE', 'DONE') ORDER BY id DESC LIMIT 1");
        $before->execute([$deviceId]);
        $wasOn = $before->fetchColumn();
        $this->cancel($deviceId);
        $this->pdo->prepare("INSERT INTO charge_jobs (device_id, target_kwh, started_at, ready_at, created_by, was_on) SELECT id, ?, ?, ?, ?, COALESCE(?, state <> 'OFF') FROM devices WHERE id = ?")
            ->execute([$targetKwh, $startedAt, $readyAt, $userId, $wasOn === false ? null : (int) $wasOn, $deviceId]);
    }

    public function cancel(int $deviceId): void
    {
        $this->pdo->prepare("UPDATE charge_jobs SET status = 'CANCELLED' WHERE device_id = ? AND status IN ('ACTIVE', 'DONE')")->execute([$deviceId]);
    }

    /** Before a reset of this clock: no request outlives the day it was set for. */
    public function cancelAll(): void
    {
        $this->pdo->exec("UPDATE charge_jobs j JOIN devices d ON d.id = j.device_id JOIN zones z ON z.id = d.zone_id
            SET j.status = 'CANCELLED' WHERE j.status <> 'CANCELLED' AND " . ($this->clock?->places('z.site_id') ?? '1 = 1'));
    }

    public function setStatus(int $id, string $status): void
    {
        $this->pdo->prepare("UPDATE charge_jobs SET status = ? WHERE id = ? AND status IN ('ACTIVE', 'DONE')")->execute([$status, $id]);
    }

    /** The first minute from $from to $to in which the charger gave power, or null. */
    public function firstPower(int $deviceId, string $from, string $to): ?string
    {
        $stmt = $this->pdo->prepare('SELECT MIN(sim_time) FROM energy_readings WHERE device_id = ? AND sim_time BETWEEN ? AND ? AND watts > 0');
        $stmt->execute([$deviceId, $from, $to]);
        $at = $stmt->fetchColumn();
        return is_string($at) ? $at : null;
    }

    /** @return array<string, float> "Y-m-d H:00:00" => kWh the charger took from $from to $to */
    public function kwhByHour(int $deviceId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DATE_FORMAT(sim_time, '%Y-%m-%d %H:00:00') AS hour, SUM(watts) / 60000 AS kwh FROM energy_readings
             WHERE device_id = ? AND sim_time BETWEEN ? AND ? GROUP BY hour ORDER BY hour"
        );
        $stmt->execute([$deviceId, $from, $to]);
        return array_map(floatval(...), $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, device_id: int, device: string, site_id: int, target_kwh: float, delivered_kwh: float, watts: float, started_at: string, ready_at: string, status: string, was_on: bool, state: string, override_until: ?string, safety_critical: bool, cut_off: bool}
     */
    private static function job(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'device_id' => (int) $r['device_id'], 'device' => (string) $r['device'], 'site_id' => (int) $r['site_id'],
            'target_kwh' => (float) $r['target_kwh'], 'delivered_kwh' => round((float) $r['delivered_kwh'], 3), 'watts' => (float) $r['watts'],
            'started_at' => (string) $r['started_at'], 'ready_at' => (string) $r['ready_at'], 'status' => (string) $r['status'], 'was_on' => (int) $r['was_on'] === 1,
            'state' => (string) $r['state'], 'override_until' => $r['override_until'] === null ? null : (string) $r['override_until'],
            'safety_critical' => (int) $r['safety_critical'] === 1, 'cut_off' => (int) $r['cut_off'] === 1,
        ];
    }
}
