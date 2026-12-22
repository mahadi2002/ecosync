<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * SQL for the savings report (FR-16): saving and putting back what a replay touches,
 * reading the replayed day, and the savings_runs table.
 * Transactions are left to the caller, which shares this PDO with SimulationRepository.
 */
class SavingsRepository
{
    private const LOCK_NAME = 'ecosync_savings_run';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** False if another savings run holds the lock. One run at a time per database server. */
    public function acquireLock(): bool
    {
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(?, 0)');
        $stmt->execute([self::LOCK_NAME]);
        return (int) $stmt->fetchColumn() === 1;
    }

    public function releaseLock(): void
    {
        $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([self::LOCK_NAME]);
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

    /**
     * Everything a replay changes, so it can be put back afterwards. The day's readings, which can be
     * hundreds of thousands of rows in a large building, stay in the database, in a temporary table.
     *
     * @return array{devices: list<array<string, mixed>>,
     *               occupancy: list<array<string, mixed>>, climate: list<array<string, mixed>>, last_state_log_id: int}
     */
    public function snapshot(string $dayStart, string $dayEnd): array
    {
        $devices = $this->pdo->query('SELECT id, state, override_until, setpoint_c FROM devices ORDER BY id')->fetchAll();

        $this->pdo->exec('DROP TEMPORARY TABLE IF EXISTS replay_readings');
        $this->pdo->exec('CREATE TEMPORARY TABLE replay_readings (id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                          device_id INT UNSIGNED NOT NULL, watts DECIMAL(8,2) NOT NULL, sim_time DATETIME NOT NULL) ENGINE=InnoDB');
        $this->pdo->prepare('INSERT INTO replay_readings SELECT id, device_id, watts, sim_time FROM energy_readings WHERE sim_time BETWEEN ? AND ?')
            ->execute([$dayStart, $dayEnd]);

        $stmt = $this->pdo->prepare(
            "SELECT zone_id, occupied, source, sim_time, created_at FROM occupancy_log
             WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ? ORDER BY id"
        );
        $stmt->execute([$dayStart, $dayEnd]);
        $occupancy = $stmt->fetchAll();

        $lastLogId = (int) $this->pdo->query('SELECT COALESCE(MAX(id), 0) FROM device_state_log')->fetchColumn();

        // SCRUM-123: the scenario's room climate rows, put back after the replay like its occupancy.
        $stmt = $this->pdo->prepare(
            "SELECT zone_id, metric, value, source, sim_time FROM climate_readings
             WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ? ORDER BY id"
        );
        $stmt->execute([$dayStart, $dayEnd]);
        $climate = $stmt->fetchAll();

        return ['devices' => $devices, 'occupancy' => $occupancy, 'climate' => $climate, 'last_state_log_id' => $lastLogId];
    }

    /**
     * Puts back what snapshot() saved: device states and overrides, the day's readings and
     * scenario occupancy rows. Rule log rows written during the replay are removed, because
     * those decisions never happened in the building.
     *
     * @param array{devices: list<array<string, mixed>>,
     *              occupancy: list<array<string, mixed>>, climate?: list<array<string, mixed>>, last_state_log_id: int} $snapshot
     */
    public function restore(array $snapshot, string $dayStart, string $dayEnd): void
    {
        $device = $this->pdo->prepare('UPDATE devices SET state = ?, override_until = ?, setpoint_c = ? WHERE id = ?');
        foreach ($snapshot['devices'] as $row) {
            $device->execute([$row['state'], $row['override_until'], $row['setpoint_c'] ?? null, $row['id']]);
        }

        $this->pdo->prepare('DELETE FROM energy_readings WHERE sim_time BETWEEN ? AND ?')->execute([$dayStart, $dayEnd]);
        $this->pdo->exec('INSERT INTO energy_readings (device_id, watts, sim_time) SELECT device_id, watts, sim_time FROM replay_readings ORDER BY id');

        $this->pdo->prepare("DELETE FROM occupancy_log WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ?")
            ->execute([$dayStart, $dayEnd]);
        $occupancy = $this->pdo->prepare(
            'INSERT INTO occupancy_log (zone_id, occupied, source, sim_time, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($snapshot['occupancy'] as $row) {
            $occupancy->execute([$row['zone_id'], $row['occupied'], $row['source'], $row['sim_time'], $row['created_at']]);
        }

        $this->pdo->prepare("DELETE FROM climate_readings WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ?")
            ->execute([$dayStart, $dayEnd]);
        $climate = $this->pdo->prepare('INSERT INTO climate_readings (zone_id, metric, value, source, sim_time) VALUES (?, ?, ?, ?, ?)');
        foreach ($snapshot['climate'] ?? [] as $row) {
            $climate->execute([$row['zone_id'], $row['metric'], $row['value'], $row['source'], $row['sim_time']]);
        }

        $this->pdo->prepare("DELETE FROM device_state_log WHERE id > ? AND source = 'RULE'")
            ->execute([$snapshot['last_state_log_id']]);
    }

    /** Start of a replay: every device ON with no manual override, so both replays start the same. */
    public function switchAllOn(): void
    {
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

    /** @param array<string, mixed>|null $byRule the split per rule (SCRUM-78), stored as JSON */
    public function insertRun(int $scenarioId, float $baselineKwh, float $automatedKwh, float $co2SavedKg, float $bdtSaved, ?array $byRule = null): int
    {
        $this->pdo->prepare(
            'INSERT INTO savings_runs (scenario_id, baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, by_rule) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$scenarioId, $baselineKwh, $automatedKwh, $co2SavedKg, $bdtSaved,
            $byRule === null ? null : json_encode($byRule, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<string, mixed>|null */
    public function findRun(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.created_at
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
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.created_at
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id
             ORDER BY r.created_at DESC, r.id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
