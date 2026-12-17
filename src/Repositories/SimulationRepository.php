<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for the simulated clock (sim_state) and what a tick writes (FR-12, FR-13). */
class SimulationRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * The single sim_state row with its scenario, locked until commit so two browser
     * tabs ticking at once can't apply the same rows twice.
     *
     * @return array{scenario_id: ?int, scenario_name: ?string, csv_path: ?string, sim_time: string,
     *               speed: int, running: bool, last_tick_real: ?string}|null
     */
    public function lockState(): ?array
    {
        $row = $this->pdo->query(
            'SELECT s.scenario_id, c.name AS scenario_name, c.csv_path, s.sim_time, s.speed, s.running, s.last_tick_real
             FROM sim_state s LEFT JOIN scenarios c ON c.id = s.scenario_id
             WHERE s.id = 1 FOR UPDATE'
        )->fetch();
        if ($row === false) {
            return null;
        }
        return [
            'scenario_id' => $row['scenario_id'] === null ? null : (int) $row['scenario_id'],
            'scenario_name' => $row['scenario_name'],
            'csv_path' => $row['csv_path'],
            'sim_time' => (string) $row['sim_time'],
            'speed' => (int) $row['speed'],
            'running' => (int) $row['running'] === 1,
            'last_tick_real' => $row['last_tick_real'],
        ];
    }

    public function saveState(?int $scenarioId, string $simTime, int $speed, bool $running, ?string $lastTickReal): void
    {
        $this->pdo->prepare(
            'UPDATE sim_state SET scenario_id = ?, sim_time = ?, speed = ?, running = ?, last_tick_real = ? WHERE id = 1'
        )->execute([$scenarioId, $simTime, $speed, (int) $running, $lastTickReal]);
    }

    public function scenarioExists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM scenarios WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetchColumn() !== false;
    }

    /** True if a zone with that name exists and the row was written. */
    public function logOccupancy(string $zoneName, bool $occupied, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
             SELECT id, ?, 'SCENARIO', ? FROM zones WHERE name = ?"
        );
        $stmt->execute([(int) $occupied, $simTime, $zoneName]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Records the reading only while the device is ON: a device the rules or a
     * person switched off draws nothing. True if a row was written.
     */
    public function logReadingIfOn(string $deviceName, float $watts, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO energy_readings (device_id, watts, sim_time)
             SELECT id, ?, ? FROM devices WHERE name = ? AND state = 'ON'"
        );
        $stmt->execute([$watts, $simTime, $deviceName]);
        return $stmt->rowCount() === 1;
    }

    /** Removes what an earlier replay of this simulated day wrote, so a reset starts clean. */
    public function clearDay(string $dayStart, string $dayEnd): void
    {
        $this->pdo->prepare('DELETE FROM energy_readings WHERE sim_time BETWEEN ? AND ?')->execute([$dayStart, $dayEnd]);
        $this->pdo->prepare("DELETE FROM occupancy_log WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ?")
            ->execute([$dayStart, $dayEnd]);
    }

    /** @return array<string, bool> zone name => occupied, from the latest log row at or before $simTime */
    public function occupancyAt(string $simTime): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.name,
                    (SELECT o.occupied FROM occupancy_log o
                     WHERE o.zone_id = z.id AND o.sim_time <= ?
                     ORDER BY o.sim_time DESC, o.id DESC LIMIT 1) AS occupied
             FROM zones z ORDER BY z.id'
        );
        $stmt->execute([$simTime]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['name']] = (int) ($row['occupied'] ?? 0) === 1;
        }
        return $out;
    }
}
