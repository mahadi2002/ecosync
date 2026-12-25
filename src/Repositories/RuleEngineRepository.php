<?php
declare(strict_types=1);

namespace App\Repositories;

use App\AppMode;
use App\Simulation\PlaceClock;
use PDO;

/** What the RuleEngine reads: the rules, the devices and how long a zone has been empty (FR-10). */
class RuleEngineRepository
{
    /**
     * SQL for an AC `d` in a room whose running safety-critical IT devices draw 500 W or more together (server racks,
     * not a camera or a switch): they need that AC, with or without people in the room.
     */
    public const COOLS_EQUIPMENT_SQL = "(d.category = 'HVAC' AND d.zone_id IN (SELECT e.zone_id FROM devices e
        WHERE e.category = 'IT_LOAD' AND e.safety_critical = 1 AND e.state = 'ON' GROUP BY e.zone_id HAVING SUM(e.rated_watt) >= 500))";

    /** The rooms whose devices the rules act on: a condition on zones z. */
    private readonly string $places;

    /**
     * @param list<int>|null $onlyRuleIds SCRUM-83 what-if: exactly these rules, enabled or not;
     *                                    null means every enabled rule (the normal case)
     * @param bool $allPlaces the live tick: also the places whose owner switched the rules on (sites.auto_rules).
     *                        The savings comparison and the planner leave it false: they are about the UIU building.
     * @param PlaceClock|null $clock only the places on this clock (CR-007)
     * @param bool $everyPlace each of them, whatever its owner chose for the rules: for the comfort settings
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly ?array $onlyRuleIds = null,
        bool $allPlaces = false,
        ?PlaceClock $clock = null,
        bool $everyPlace = false,
    ) {
        $uiu = 'z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL;
        $places = match (true) {
            $everyPlace => '1 = 1',
            $allPlaces => "($uiu OR z.site_id IN (SELECT id FROM sites WHERE auto_rules = 1 AND parked_for IS NULL))",
            default => $uiu,
        };
        $this->places = $clock === null ? $places : "($places AND " . $clock->places('z.site_id') . ')';
    }

    /**
     * Enabled rules, first to be applied first (priority 1 beats priority 2).
     * With $onlyRuleIds: those rules instead, whether enabled or not, in the same order.
     *
     * @return list<array{id: int, name: string, condition_key: string, action_key: string, priority: int, grace_minutes: int}>
     */
    public function enabledRules(): array
    {
        if ($this->onlyRuleIds === null) {
            $rows = $this->pdo->query(
                'SELECT id, name, condition_key, action_key, priority, grace_minutes
                 FROM rules WHERE enabled = 1 ORDER BY priority, id'
            )->fetchAll();
        } elseif ($this->onlyRuleIds === []) {
            $rows = [];
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT id, name, condition_key, action_key, priority, grace_minutes
                 FROM rules WHERE id IN (' . implode(',', array_fill(0, count($this->onlyRuleIds), '?')) . ')
                 ORDER BY priority, id'
            );
            $stmt->execute($this->onlyRuleIds);
            $rows = $stmt->fetchAll();
        }
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'condition_key' => (string) $r['condition_key'],
            'action_key' => (string) $r['action_key'],
            'priority' => (int) $r['priority'],
            'grace_minutes' => (int) $r['grace_minutes'],
        ], $rows);
    }

    /**
     * The devices the rules act on. CR-002 (decided by the owner, 22 Dec 2026): the rules are the UIU building's,
     * run by the UIU account, so they always act on the UIU Space (the default site). Another Space is left alone
     * unless its own owner switched the rules on for it (audit J-2, sites.auto_rules).
     *
     * Only the categories a rule can act on (RuleEngine::intents): PAUSED and THROTTLED are EV charger states.
     *
     * @return list<array<string, mixed>>
     */
    public function devices(): array
    {
        return $this->pdo->query(
            'SELECT d.id, d.zone_id, z.name AS zone, d.name, d.category, d.setpoint_c, d.safety_critical, d.state, d.override_until,
                    (COALESCE(st.solar_kw, 0) > 0 OR st.id = ' . SiteRepository::DEFAULT_SITE_SQL . ") AS own_solar,
                    " . self::COOLS_EQUIPMENT_SQL . " AS cools_equipment
             FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites st ON st.id = z.site_id
             WHERE {$this->places}
               AND d.category IN ('LIGHTING', 'HVAC', 'EV_CHARGER')
             ORDER BY d.id"
        )->fetchAll();
    }

    /**
     * Zones whose latest occupancy row at or before $simTime says occupied (SCRUM-77, rule 5).
     *
     * @return list<int>
     */
    public function occupiedZoneIds(string $simTime): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.id FROM zones z
             WHERE (SELECT o.occupied FROM occupancy_log o WHERE o.zone_id = z.id AND o.sim_time <= ?
                    ORDER BY o.sim_time DESC, o.id DESC LIMIT 1) = 1
               AND ' . $this->places . '
             ORDER BY z.id'
        );
        $stmt->execute([$simTime]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Who made the device's latest state change (RULE, MANUAL, ...), or null when it never changed. */
    public function lastChangeSource(int $deviceId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT source FROM device_state_log WHERE device_id = ? AND from_state <> to_state
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$deviceId]);
        $source = $stmt->fetchColumn();
        return $source === false ? null : (string) $source;
    }

    /**
     * Who made the device's latest setpoint change (an ON -> ON or OFF -> OFF row), or null when
     * none is logged (SCRUM-90). A person's setpoint change must log a MANUAL row to be kept.
     */
    public function lastSetpointSource(int $deviceId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT source FROM device_state_log WHERE device_id = ? AND from_state = to_state AND ' . DeviceStateRepository::A_CHANGE_SQL . '
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$deviceId]);
        $source = $stmt->fetchColumn();
        return $source === false ? null : (string) $source;
    }

    /**
     * Since when each empty zone has been empty at $simTime, by zone id. A zone that
     * is occupied or has no occupancy rows yet (nobody ever checked in or out) is left out: unknown is not empty. The latest row at or before $simTime
     * decides; the empty spell starts at the first "empty" row after the last "occupied" row (or at the latest
     * row, when somebody came and left in the same minute). A sensor that said "empty" and then went silent is not
     * believed: its room is unknown too.
     * One query for the whole building: two per room took most of a tick at 120 rooms.
     *
     * @return array<int, string>
     */
    public function emptySince(string $simTime): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.id, COALESCE((SELECT MIN(e.sim_time) FROM occupancy_log e
                           WHERE e.zone_id = z.id AND e.occupied = 0 AND e.sim_time <= ?
                             AND e.sim_time > COALESCE((SELECT MAX(b.sim_time) FROM occupancy_log b
                                 WHERE b.zone_id = z.id AND b.occupied = 1 AND b.sim_time <= ?), \'1000-01-01\')),
                           (SELECT MAX(l.sim_time) FROM occupancy_log l WHERE l.zone_id = z.id AND l.sim_time <= ?)) AS since
             FROM zones z
             WHERE (SELECT o.occupied FROM occupancy_log o WHERE o.zone_id = z.id AND o.sim_time <= ?
                    ORDER BY o.sim_time DESC, o.id DESC LIMIT 1) = 0
               AND NOT (COALESCE(z.sensor_seen_at < ? - INTERVAL ' . AppMode::SENSOR_SILENT_MINUTES . ' MINUTE, 0)
                    AND (SELECT o.source FROM occupancy_log o WHERE o.zone_id = z.id AND o.sim_time <= ?
                         ORDER BY o.sim_time DESC, o.id DESC LIMIT 1) = \'SENSOR\')
               AND ' . $this->places . '
             ORDER BY z.id'
        );
        $stmt->execute(array_fill(0, 6, $simTime));
        $since = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['since'] !== null) {
                $since[(int) $row['id']] = (string) $row['since'];
            }
        }
        return $since;
    }
}
