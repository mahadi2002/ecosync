<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Simulation\PlaceClock;
use PDO;

/** SCRUM-123: zone_comfort thresholds, and the devices comfort rules may switch. */
final class ComfortRepository
{
    /** The categories a comfort rule switches: fans and the AC to cool, heaters to warm. */
    public const CATEGORIES = ['FAN', 'HVAC', 'HEATER'];

    private readonly PDO $pdo;

    /** @param PlaceClock|null $clock devices() keep to the places on this clock (CR-007); null: every place */
    public function __construct(?PDO $pdo = null, private readonly ?PlaceClock $clock = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    /** @return array<int, array{hot_c: float, cold_c: float, enabled: bool}> zone id => its own thresholds */
    public function thresholds(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT zone_id, hot_c, cold_c, enabled FROM zone_comfort')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['zone_id']] = ['hot_c' => (float) $r['hot_c'], 'cold_c' => (float) $r['cold_c'], 'enabled' => (bool) $r['enabled']];
        }
        return $out;
    }

    public function saveThresholds(int $zoneId, float $hotC, float $coldC, bool $enabled): void
    {
        $this->pdo->prepare(
            'INSERT INTO zone_comfort (zone_id, hot_c, cold_c, enabled) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE hot_c = VALUES(hot_c), cold_c = VALUES(cold_c), enabled = VALUES(enabled)'
        )->execute([$zoneId, $hotC, $coldC, (int) $enabled]);
    }

    /**
     * The fans, ACs and heaters, with their zone and who changed them last. A rule that only moved the setpoint of a
     * running AC (ON to ON) does not count, or comfort would forget that it switched this AC on and never switch it off.
     *
     * @return list<array{id: int, name: string, category: string, state: string, safety_critical: int,
     *     override_until: ?string, zone_id: int, zone: string, last_source: ?string, cools_equipment: bool}>
     */
    public function devices(): array
    {
        $rows = $this->pdo->query(
            "SELECT d.id, d.name, d.category, d.state, d.safety_critical, d.override_until, z.id AS zone_id, z.name AS zone,
                    (SELECT l.source FROM device_state_log l WHERE l.device_id = d.id AND " . DeviceStateRepository::A_CHANGE_SQL . "
                        AND (l.source <> 'RULE' OR l.from_state <> l.to_state) ORDER BY l.id DESC LIMIT 1) AS last_source,
                    " . RuleEngineRepository::COOLS_EQUIPMENT_SQL . " AS cools_equipment
             FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id
             WHERE d.category IN ('FAN', 'HVAC', 'HEATER') AND s.parked_for IS NULL AND " . ($this->clock?->places('z.site_id') ?? '1 = 1') . ' ORDER BY z.id, d.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'category' => (string) $r['category'],
            'state' => (string) $r['state'],
            'safety_critical' => (int) $r['safety_critical'],
            'override_until' => $r['override_until'] !== null ? (string) $r['override_until'] : null,
            'zone_id' => (int) $r['zone_id'],
            'zone' => (string) $r['zone'],
            'last_source' => $r['last_source'] !== null ? (string) $r['last_source'] : null,
            'cools_equipment' => (bool) $r['cools_equipment'],
        ], $rows);
    }

    /**
     * Every zone with its site's creator, for the settings page and the permission check.
     *
     * @return list<array{id: int, name: string, site_id: ?int, site: ?string, created_by: ?int}>
     */
    public function zones(): array
    {
        $rows = $this->pdo->query(
            'SELECT z.id, z.name, z.site_id, s.name AS site, s.created_by
             FROM zones z LEFT JOIN sites s ON s.id = z.site_id ORDER BY z.site_id, z.name'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'site_id' => $r['site_id'] !== null ? (int) $r['site_id'] : null,
            'site' => $r['site'] !== null ? (string) $r['site'] : null,
            'created_by' => $r['created_by'] !== null ? (int) $r['created_by'] : null,
        ], $rows);
    }
}
