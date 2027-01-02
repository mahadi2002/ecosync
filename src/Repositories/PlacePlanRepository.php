<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * SQL for changing a place's plan and for the building builder (CR-005). The composite foreign keys cascade:
 * giving a floor another site_id moves its units and rooms with it. Transactions belong to the caller.
 */
final class PlacePlanRepository
{
    private const INSERT_CHUNK = 200;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * The user's places in use, or one of them.
     *
     * @return list<array{id: int, name: string, type: string, type_label: ?string, is_default: bool, auto_rules: bool, caretakers: bool, parked_id: ?int}>
     */
    public function places(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.id, s.name, s.type, s.type_label, s.id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default, s.auto_rules, s.caretaker_code IS NOT NULL AS caretakers, p.id AS parked_id
             FROM sites s LEFT JOIN sites p ON p.parked_for = s.id
             WHERE s.created_by = ? AND s.parked_for IS NULL ORDER BY s.id'
        );
        $stmt->execute([$userId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'type' => (string) $r['type'],
            'type_label' => $r['type_label'] === null ? null : (string) $r['type_label'],
            'is_default' => (int) $r['is_default'] === 1,
            'auto_rules' => (int) $r['auto_rules'] === 1,
            'caretakers' => (int) $r['caretakers'] === 1,
            'parked_id' => $r['parked_id'] === null ? null : (int) $r['parked_id'],
        ], $stmt->fetchAll());
    }

    /** @return list<array{id: int, label: string, sort_order: int}> bottom up */
    public function floors(int $siteId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, label, sort_order FROM floors WHERE site_id = ? ORDER BY sort_order, label, id');
        $stmt->execute([$siteId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'label' => (string) $r['label'], 'sort_order' => (int) $r['sort_order'],
        ], $stmt->fetchAll());
    }

    /** @return list<array{id: int, name: string, floor_id: ?int, unit_id: ?int, devices: int, safety: list<string>}> safety: its safety-critical devices */
    public function rooms(int $siteId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.id, z.name, u.floor_id, z.unit_id, (SELECT COUNT(*) FROM devices d WHERE d.zone_id = z.id) AS devices
             FROM zones z LEFT JOIN units u ON u.id = z.unit_id LEFT JOIN floors f ON f.id = u.floor_id
             WHERE z.site_id = ? ORDER BY f.sort_order, z.name, z.id'
        );
        $stmt->execute([$siteId]);
        $safety = $this->pdo->prepare('SELECT d.zone_id, d.name FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.safety_critical = 1 ORDER BY d.name, d.id');
        $safety->execute([$siteId]);
        $safe = $safety->fetchAll(PDO::FETCH_COLUMN | PDO::FETCH_GROUP);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'floor_id' => $r['floor_id'] === null ? null : (int) $r['floor_id'],
            'unit_id' => $r['unit_id'] === null ? null : (int) $r['unit_id'],
            'devices' => (int) $r['devices'],
            'safety' => $safe[$r['id']] ?? [],
        ], $stmt->fetchAll());
    }

    /** @return list<array{id: int, name: string, type: string}> */
    private function units(int $floorId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, type FROM units WHERE floor_id = ? ORDER BY id');
        $stmt->execute([$floorId]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'type' => (string) $r['type'],
        ], $stmt->fetchAll());
    }

    /** Serialises two plan changes of one place. */
    public function lockSite(int $siteId): void
    {
        $this->pdo->prepare('SELECT id FROM sites WHERE id = ? OR parked_for = ? FOR UPDATE')->execute([$siteId, $siteId]);
    }

    /** The site that holds what is set aside from $siteId, made if there is none. */
    public function parkedSite(int $siteId): int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM sites WHERE parked_for = ?');
        $stmt->execute([$siteId]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }
        $this->pdo->prepare('INSERT INTO sites (name, type, type_label, created_by, parked_for) SELECT name, type, type_label, created_by, id FROM sites WHERE id = ?')
            ->execute([$siteId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Removes the holding site once nothing is set aside. */
    public function dropParkedSiteIfEmpty(int $siteId): void
    {
        $this->pdo->prepare(
            'DELETE FROM sites WHERE parked_for = ? AND NOT EXISTS (SELECT 1 FROM floors f WHERE f.site_id = sites.id)
             AND NOT EXISTS (SELECT 1 FROM zones z WHERE z.site_id = sites.id)'
        )->execute([$siteId]);
    }

    /** Every room of the user, set aside or not. */
    public function countRooms(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM zones z JOIN sites s ON s.id = z.site_id WHERE s.created_by = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** Every device of the account, rooms set aside included. */
    public function countDevices(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE s.created_by = ?');
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /** Real devices (MQTT) in a site's rooms: the ones EcoSync could not simply stop watching. */
    public function realDevices(int $siteId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.driver IS NOT NULL');
        $stmt->execute([$siteId]);
        return (int) $stmt->fetchColumn();
    }

    /** Everything in the site off, logged as the user's change, so it draws nothing while it is set aside. */
    public function switchAllOff(int $siteId, int $userId): void
    {
        $this->pdo->prepare(
            "INSERT INTO device_state_log (device_id, from_state, to_state, source, user_id, sim_time, reason)
             SELECT d.id, d.state, 'OFF', 'MANUAL', ?, ?, 'Set aside when the plan changed'
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.state <> 'OFF'"
        )->execute([$userId, (new ClockRepository($this->pdo))->ofSite($siteId), $siteId]);
        $this->pdo->prepare(
            "UPDATE devices d JOIN zones z ON z.id = d.zone_id SET d.state = 'OFF', d.override_until = NULL WHERE z.site_id = ? AND d.state <> 'OFF'"
        )->execute([$siteId]);
    }

    /** Moves a floor with its units and rooms. A floor of the same label in the other site takes them in. */
    public function moveFloor(int $floorId, string $label, int $toSite): void
    {
        $stmt = $this->pdo->prepare('SELECT z.id FROM zones z JOIN units u ON u.id = z.unit_id WHERE u.floor_id = ?');
        $stmt->execute([$floorId]);
        foreach (array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)) as $zoneId) {
            $this->freeName($zoneId, $toSite);
        }
        $target = $this->floorId($toSite, $label);
        if ($target === null) {
            $this->pdo->prepare('UPDATE floors SET site_id = ? WHERE id = ?')->execute([$toSite, $floorId]);
            return;
        }
        $there = array_column($this->units($target), 'id', 'name');
        foreach ($this->units($floorId) as $unit) {
            if (isset($there[$unit['name']])) {
                $this->pdo->prepare('UPDATE zones SET unit_id = ?, site_id = ? WHERE unit_id = ?')->execute([$there[$unit['name']], $toSite, $unit['id']]);
                $this->pdo->prepare('DELETE FROM units WHERE id = ?')->execute([$unit['id']]);
            } else {
                $this->pdo->prepare('UPDATE units SET floor_id = ?, site_id = ? WHERE id = ?')->execute([$target, $toSite, $unit['id']]);
            }
        }
        $this->pdo->prepare('DELETE FROM floors WHERE id = ?')->execute([$floorId]);
    }

    /** Moves one room to the same floor and unit (by name) of the other site, made if missing. */
    public function moveRoom(int $zoneId, int $toSite): void
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id AS unit_id, u.name, u.type, f.id AS floor_id, f.label, f.sort_order FROM zones z
             JOIN units u ON u.id = z.unit_id JOIN floors f ON f.id = u.floor_id WHERE z.id = ?'
        );
        $stmt->execute([$zoneId]);
        $from = $stmt->fetch();
        if ($from === false) {
            return;
        }
        $floor = $this->floorId($toSite, (string) $from['label']) ?? $this->addFloor($toSite, (string) $from['label'], (int) $from['sort_order']);
        $unit = $this->unitId($floor, (string) $from['name']) ?? $this->addUnit($floor, $toSite, (string) $from['name'], (string) $from['type']);
        $this->freeName($zoneId, $toSite);
        $this->pdo->prepare('UPDATE zones SET unit_id = ?, site_id = ? WHERE id = ?')->execute([$unit, $toSite, $zoneId]);
        $this->pdo->prepare('DELETE FROM units WHERE id = ? AND NOT EXISTS (SELECT 1 FROM zones z WHERE z.unit_id = units.id)')->execute([$from['unit_id']]);
        $this->pdo->prepare('DELETE FROM floors WHERE id = ? AND NOT EXISTS (SELECT 1 FROM units u WHERE u.floor_id = floors.id)')->execute([$from['floor_id']]);
    }

    public function setAutoRules(int $siteId, bool $on): void
    {
        $this->pdo->prepare('UPDATE sites SET auto_rules = ? WHERE id = ?')->execute([(int) $on, $siteId]);
    }

    /** @param string|null $hash the hash of the caretakers' code, or null: everybody may check in */
    public function setCaretakerCode(int $siteId, ?string $hash): void
    {
        $this->pdo->prepare('UPDATE sites SET caretaker_code = ? WHERE id = ?')->execute([$hash, $siteId]);
    }

    /** @return array{type: string, type_label: ?string}|null what the place was when its rooms were set aside */
    public function typeBefore(int $siteId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT type, type_label FROM sites WHERE parked_for = ?');
        $stmt->execute([$siteId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? ['type' => (string) $row['type'], 'type_label' => $row['type_label'] === null ? null : (string) $row['type_label']] : null;
    }

    public function setType(int $siteId, string $type, ?string $label = null): void
    {
        $this->pdo->prepare('UPDATE sites SET type = ?, type_label = ? WHERE id = ? AND type <> ?')->execute([$type, $label, $siteId, $type]);
    }

    public function floorId(int $siteId, string $label): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM floors WHERE site_id = ? AND label = ?');
        $stmt->execute([$siteId, $label]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    /** The number of a floor, which its rooms carry too. */
    public function floorOrder(int $floorId): int
    {
        $stmt = $this->pdo->prepare('SELECT sort_order FROM floors WHERE id = ?');
        $stmt->execute([$floorId]);
        return (int) $stmt->fetchColumn();
    }

    public function unitId(int $floorId, string $name): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM units WHERE floor_id = ? AND name = ?');
        $stmt->execute([$floorId, $name]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int) $id;
    }

    public function addFloor(int $siteId, string $label, int $sortOrder): int
    {
        $this->pdo->prepare('INSERT INTO floors (site_id, label, sort_order) VALUES (?, ?, ?)')->execute([$siteId, $label, $sortOrder]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addUnit(int $floorId, int $siteId, string $name, string $type): int
    {
        $this->pdo->prepare('INSERT INTO units (floor_id, site_id, name, type) VALUES (?, ?, ?, ?)')->execute([$floorId, $siteId, $name, $type]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addRoom(int $siteId, int $unitId, string $name, int $floor, string $type): int
    {
        $this->pdo->prepare('INSERT INTO zones (site_id, unit_id, name, floor, type, description, qr_token) VALUES (?, ?, ?, ?, ?, \'\', ?)')
            ->execute([$siteId, $unitId, $name, $floor, $type, bin2hex(random_bytes(16))]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param list<array{zone_id: int, name: string, category: string, watts: int}> $devices all start switched off */
    public function addDevices(array $devices): void
    {
        foreach (array_chunk($devices, self::INSERT_CHUNK) as $chunk) {
            $values = [];
            foreach ($chunk as $d) {
                array_push($values, $d['zone_id'], $d['name'], $d['category'], $d['watts'], $d['category'] === 'HVAC' ? 24.0 : null);
            }
            $this->pdo->prepare(
                "INSERT INTO devices (zone_id, name, category, rated_watt, watt_source, setpoint_c, state) VALUES "
                . implode(', ', array_fill(0, count($chunk), "(?, ?, ?, ?, 'TYPICAL', ?, 'OFF')"))
            )->execute($values);
        }
    }

    /** Room names are unique in a site: a room whose name is taken there becomes "Room 1 (2)" before it moves. */
    private function freeName(int $zoneId, int $toSite): void
    {
        $taken = $this->pdo->prepare('SELECT COUNT(*) FROM zones WHERE site_id = ? AND name = ? AND id <> ?');
        $stmt = $this->pdo->prepare('SELECT name FROM zones WHERE id = ?');
        $stmt->execute([$zoneId]);
        $name = (string) $stmt->fetchColumn();
        $free = $name;
        for ($n = 2; ; $n++) {
            $taken->execute([$toSite, $free, $zoneId]);
            if ((int) $taken->fetchColumn() === 0) {
                break;
            }
            $free = mb_substr($name, 0, 92) . " ($n)";
        }
        if ($free !== $name) {
            $this->pdo->prepare('UPDATE zones SET name = ? WHERE id = ?')->execute([$free, $zoneId]);
        }
    }
}
