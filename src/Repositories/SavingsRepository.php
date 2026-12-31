<?php
declare(strict_types=1);

namespace App\Repositories;

use LogicException;
use PDO;

/**
 * SQL for the savings report (FR-16): the private copy of the tables a replay runs on,
 * reading the replayed day, and the savings_runs table.
 * The caller shares this PDO with SimulationRepository and the rules, so they use the copy too.
 */
class SavingsRepository
{
    private const LOCK_NAME = 'ecosync_savings_run_';

    /** True between beginPrivateCopy() and endPrivateCopy(). */
    private bool $privateCopy = false;

    /** The ids of the rules that pause EV charging: what they hold back is not a saving. */
    public const PAUSE_RULES_SQL = "(SELECT GROUP_CONCAT(id) FROM rules WHERE site_id IS NULL AND action_key IN ('PAUSE_EV_CHARGERS', 'PAUSE_EV_AT_PEAK'))";

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** False if another savings run holds the lock. One run at a time per database: two would only slow each other. */
    public function acquireLock(): bool
    {
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(CONCAT(?, MD5(DATABASE())), 0)');
        $stmt->execute([self::LOCK_NAME]);
        return (int) $stmt->fetchColumn() === 1;
    }

    public function releaseLock(): void
    {
        $this->pdo->prepare('SELECT RELEASE_LOCK(CONCAT(?, MD5(DATABASE())))')->execute([self::LOCK_NAME]);
    }

    /** @return array<int, string> device id => state */
    public function deviceStates(): array
    {
        $states = [];
        foreach ($this->pdo->query('SELECT id, state FROM devices ORDER BY id')->fetchAll() as $row) {
            $states[(int) $row['id']] = (string) $row['state'];
        }
        return $states;
    }

    /** @return array<int, int> device id => the id of its place, whose price it pays */
    public function deviceSites(): array
    {
        return array_map(intval(...), $this->pdo->query('SELECT d.id, z.site_id FROM devices d JOIN zones z ON z.id = d.zone_id')->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @return list<array{id: int, name: string, category: string, safety_critical: bool, room: string}> the UIU building's devices with their room */
    public function devicesWithRoom(): array
    {
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'category' => (string) $r['category'],
            'safety_critical' => (int) $r['safety_critical'] === 1, 'room' => (string) $r['room'],
        ], $this->pdo->query('SELECT d.id, d.name, d.category, d.safety_critical, z.name AS room FROM devices d JOIN zones z ON z.id = d.zone_id
            WHERE z.site_id = ' . SiteRepository::DEFAULT_SITE_SQL . ' ORDER BY d.id')->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Gives this connection its own copy of the tables a replay writes to (CALC-6, A-7). Each copy is a temporary
     * table with the real table's name, so every query on this connection reads and writes the copy, while every
     * other connection goes on seeing the real tables. The copies hold only what the replay needs: the
     * scenario's own rows and the readings of the day are left out, because the replay writes them again.
     * They end with endPrivateCopy(), or with the connection if the request dies.
     */
    public function beginPrivateCopy(string $dayStart, string $dayEnd): void
    {
        $this->endPrivateCopy();
        $rows = [
            'sim_state' => ['1 = 1', []],
            'devices' => ['1 = 1', []],
            // The latest state change and the latest setpoint change of each device: the comfort rules ask who made them.
            'device_state_log' => ['id IN (SELECT MAX(id) FROM device_state_log WHERE ' . DeviceStateRepository::A_CHANGE_SQL . ' GROUP BY device_id, from_state = to_state)', []],
            'occupancy_log' => ["sim_time <= ? AND NOT (source = 'SCENARIO' AND sim_time >= ?)", [$dayEnd, $dayStart]],
            'climate_readings' => null,
            'energy_readings' => null,
            'device_energy_hours' => null,
        ];
        foreach ($rows as $table => $filter) {
            // Built under another name first: once the copy has the real name, the real table is out of reach.
            $this->pdo->exec("DROP TEMPORARY TABLE IF EXISTS replay_$table");
            $this->pdo->exec("CREATE TEMPORARY TABLE replay_$table LIKE $table");
            if ($filter !== null) {
                $this->pdo->prepare("INSERT INTO replay_$table SELECT * FROM $table WHERE $filter[0]")->execute($filter[1]);
            }
            $this->pdo->exec("ALTER TABLE replay_$table RENAME TO $table");
        }
        $this->privateCopy = true;
    }

    /** Drops the copies, so this connection sees the real tables again. Safe to call when there are none. */
    public function endPrivateCopy(): void
    {
        $this->privateCopy = false;
        $this->pdo->exec('DROP TEMPORARY TABLE IF EXISTS sim_state, devices, device_state_log, occupancy_log, climate_readings, energy_readings, device_energy_hours');
    }

    /** Start of a replay: every device ON with no manual override, so both replays start the same. Only on the private copy. */
    public function switchAllOn(): void
    {
        if (!$this->privateCopy) {
            throw new LogicException('A replay may only run on its private copy.');
        }
        $this->pdo->exec("UPDATE devices SET state = 'ON', override_until = NULL,
                          setpoint_c = IF(category = 'HVAC', 24.0, setpoint_c)");
    }

    /** @return list<array{device_id: int, second: int, watts: float}> the day's readings, seconds from 00:00 */
    public function readingsOfDay(string $dayStart, string $dayEnd): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT device_id, watts, TIME_TO_SEC(TIME(sim_time)) AS second
             FROM energy_readings WHERE sim_time BETWEEN ? AND ? ORDER BY sim_time, id'
        );
        $stmt->execute([$dayStart, $dayEnd]);
        return array_map(static fn (array $row): array => [
            'device_id' => (int) $row['device_id'],
            'second' => (int) $row['second'],
            'watts' => (float) $row['watts'],
        ], $stmt->fetchAll());
    }

    /**
     * @param array<string, mixed>|null $byRule the split per rule (SCRUM-78), stored as JSON
     * @param array<string, float>|null $careful SavingsCalculator::careful(), stored as JSON
     */
    public function insertRun(int $scenarioId, float $baselineKwh, float $automatedKwh, float $co2SavedKg, float $bdtSaved, ?array $byRule = null, ?string $priceNote = null, ?array $careful = null): int
    {
        $this->pdo->prepare(
            'INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, by_rule, price_note, careful) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$scenarioId, $baselineKwh, $automatedKwh, $co2SavedKg, $bdtSaved,
            $byRule === null ? null : json_encode($byRule, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
            $priceNote === null ? null : mb_substr($priceNote, 0, 255),
            $careful === null ? null : json_encode($careful, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<int> */
    public function chargingPauseRuleIds(): array
    {
        return array_map(intval(...), array_filter(explode(',', (string) $this->pdo->query('SELECT ' . self::PAUSE_RULES_SQL)->fetchColumn())));
    }

    /** @return array<string, mixed>|null */
    public function findRun(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.price_note, r.careful, r.created_at, ' . self::PAUSE_RULES_SQL . ' AS pause_rules
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id WHERE r.id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> newest first */
    public function recentRuns(int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.price_note, r.careful, r.created_at, ' . self::PAUSE_RULES_SQL . ' AS pause_rules
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id
             ORDER BY r.created_at DESC, r.id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
