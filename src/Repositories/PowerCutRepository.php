<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use PDO;

/** SQL of the power-cut drill: sites.power_cut_since and devices.in_power_cut. */
final class PowerCutRepository
{
    /** @param PlaceClock|null $clock down() keeps to the places on this clock (CR-007); null: every place */
    public function __construct(private readonly PDO $pdo, private readonly ?PlaceClock $clock = null)
    {
    }

    /** @return list<array{id: int, name: string, created_by: ?int, battery_kwh: float, since: ?string}> */
    public function places(SpaceScope $scope): array
    {
        return array_map(self::place(...), $this->pdo->query(
            'SELECT id, name, created_by, battery_kwh, power_cut_since FROM sites WHERE parked_for IS NULL AND ' . $scope->sql('id') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array{id: int, name: string, created_by: ?int, battery_kwh: float, since: ?string}|null */
    public function find(int $siteId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, created_by, battery_kwh, power_cut_since FROM sites WHERE id = ? AND parked_for IS NULL');
        $stmt->execute([$siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::place($row) : null;
    }

    /** @return list<int> the places without a grid */
    public function down(): array
    {
        return array_map(intval(...), $this->pdo->query(
            'SELECT id FROM sites WHERE power_cut_since IS NOT NULL AND ' . ($this->clock?->places('id') ?? '1 = 1') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    /** False when the place already was in that state, so two clicks at once start one cut. */
    public function setCut(int $siteId, ?string $since): bool
    {
        $stmt = $this->pdo->prepare('UPDATE sites SET power_cut_since = ? WHERE id = ? AND (power_cut_since IS NULL) = ?');
        $stmt->execute([$since, $siteId, (int) ($since !== null)]);
        return $stmt->rowCount() === 1;
    }

    public function setChoice(int $deviceId, ?string $choice): void
    {
        $this->pdo->prepare('UPDATE devices SET in_power_cut = ? WHERE id = ?')->execute([$choice, $deviceId]);
    }

    /**
     * The place's devices that draw power now, or that a cut switched off ($shedReason is the newest reason in their
     * log), with their watts: the latest reading of the day, else the rated watts (as EnergyFlowRepository::loadNow). A paused charger draws nothing.
     * on_by_hand: when a person switched it on, if nothing changed it since.
     *
     * @return list<array{id: int, name: string, room: string, category: string, safety_critical: bool, state: string, choice: ?string, watts: float, shed: bool, on_by_hand: ?string}>
     */
    public function devices(int $siteId, string $now, string $shedReason): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM (
                SELECT d.id, d.name, z.name AS room, d.category, d.safety_critical, d.state, d.in_power_cut,
                       IF(d.state = 'PAUSED' OR (d.state = 'OFF' AND l.from_state = 'PAUSED'), 0,
                          COALESCE((SELECT r.watts FROM energy_readings r WHERE r.device_id = d.id AND r.sim_time BETWEEN ? AND ?
                                    ORDER BY r.sim_time DESC, r.id DESC LIMIT 1), d.rated_watt)) AS watts,
                       d.state = 'OFF' AND COALESCE(l.reason, '') = ? AS shed,
                       IF(d.state = 'ON' AND l.to_state = 'ON' AND l.source = 'MANUAL' AND l.user_id IS NOT NULL AND l.reason IS NULL, l.sim_time, NULL) AS on_by_hand
                FROM devices d JOIN zones z ON z.id = d.zone_id
                LEFT JOIN device_state_log l ON l.id = (SELECT MAX(n.id) FROM device_state_log n WHERE n.device_id = d.id)
                WHERE z.site_id = ?) x
             WHERE state <> 'OFF' OR shed = 1 ORDER BY watts DESC, id"
        );
        $stmt->execute([substr($now, 0, 10) . ' 00:00:00', $now, $shedReason, $siteId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'room' => (string) $r['room'], 'category' => (string) $r['category'],
            'safety_critical' => (int) $r['safety_critical'] === 1, 'state' => (string) $r['state'],
            'choice' => $r['in_power_cut'] === null ? null : (string) $r['in_power_cut'],
            'watts' => (float) $r['watts'], 'shed' => (int) $r['shed'] === 1,
            'on_by_hand' => $r['on_by_hand'] === null ? null : (string) $r['on_by_hand'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * @param array<string, mixed> $r
     * @return array{id: int, name: string, created_by: ?int, battery_kwh: float, since: ?string}
     */
    private static function place(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'name' => (string) $r['name'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
            'battery_kwh' => (float) ($r['battery_kwh'] ?? 0),
            'since' => $r['power_cut_since'] === null ? null : (string) $r['power_cut_since'],
        ];
    }
}
