<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Services\DeviceToggleService;
use App\Services\SpaceScope;
use App\Simulation\EnergyIntegrator;
use App\Simulation\RuleEngine;
use PDO;

/** The switches behind the estimated savings, of the viewer's places other than the UIU building (it has its comparison). */
final class AvoidedUseRepository
{
    // Left out: a charger or a fridge makes up for the time it was off, so little or nothing is saved.
    private const CATCHES_UP = "('EV_CHARGER', 'REFRIGERATION')";

    public function __construct(private readonly PDO $pdo, private readonly SpaceScope $scope)
    {
    }

    /** @return list<array{id: int, name: string}> */
    public function places(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name']], $this->pdo->query(
            'SELECT id, name FROM sites WHERE parked_for IS NULL AND id <> ' . SiteRepository::DEFAULT_SITE_SQL . ' AND ' . $this->scope->sql('id') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<int, float> device id => watts while on, for an AC at its setpoint of now */
    public function watts(int $siteId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT d.id, d.rated_watt * IF(d.category = 'HVAC', 1 - " . EnergyIntegrator::HVAC_REDUCTION_PER_C . ' * GREATEST(0, COALESCE(d.setpoint_c, 0) - ' . RuleEngine::SETPOINT_NORMAL_C . '), 1)
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.category NOT IN ' . self::CATCHES_UP
        );
        $stmt->execute([$siteId]);
        return array_map('floatval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Every switch in the period and each device's last one before it, in the time of the place.
     *
     * @return list<array{device_id: int, at: string, on: bool, by: string}>
     */
    public function changes(int $siteId, string $from, string $until): array
    {
        $changes = "l.from_state <> l.to_state AND l.sim_time IS NOT NULL";
        $stmt = $this->pdo->prepare(
            "SELECT l.device_id, l.sim_time, l.to_state = 'ON' AS is_on,
                    IF(l.source = 'MANUAL', IF(l.reason = ?, 'EVERYONE_LEFT', 'PERSON'), l.source) AS switched_by
             FROM device_state_log l JOIN devices d ON d.id = l.device_id JOIN zones z ON z.id = d.zone_id
             WHERE z.site_id = ? AND d.category NOT IN " . self::CATCHES_UP . " AND $changes AND l.sim_time < ?
               AND l.sim_time >= COALESCE((SELECT MAX(p.sim_time) FROM device_state_log p
                                           WHERE p.device_id = d.id AND p.from_state <> p.to_state AND p.sim_time < ?), ?)
             ORDER BY l.device_id, l.sim_time, l.id"
        );
        $stmt->execute([DeviceToggleService::EVERYONE_LEFT, $siteId, $until, $from, $from]);
        return array_map(static fn (array $r): array => [
            'device_id' => (int) $r['device_id'],
            'at' => (string) $r['sim_time'],
            'on' => (int) $r['is_on'] === 1,
            'by' => (string) $r['switched_by'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}
