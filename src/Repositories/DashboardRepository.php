<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Read-only queries behind GET /api/dashboard.php (FR-07, FR-08, FR-09). */
class DashboardRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> every zone, by floor and name */
    public function zones(): array
    {
        return $this->pdo->query(
            'SELECT id, name, floor, type, occupied FROM zones ORDER BY floor, name, id'
        )->fetchAll();
    }

    /** @return list<array<string, mixed>> every device, by zone and name */
    public function devices(): array
    {
        return $this->pdo->query(
            'SELECT id, zone_id, name, category, rated_watt, priority, safety_critical, state,
                    override_until, active_hours, energy_kwh
             FROM devices ORDER BY zone_id, name, id'
        )->fetchAll();
    }

    /**
     * The cached API answers, written by ExternalDataService (P4).
     *
     * @return array<string, array{payload: mixed, fetched_at: string, ok: int}> source => row
     */
    public function externalCache(): array
    {
        $rows = $this->pdo->query('SELECT source, payload, fetched_at, ok FROM external_cache')->fetchAll();
        $bySource = [];
        foreach ($rows as $row) {
            $bySource[$row['source']] = [
                'payload' => json_decode((string) $row['payload'], true),
                'fetched_at' => $row['fetched_at'],
                'ok' => (int) $row['ok'],
            ];
        }
        return $bySource;
    }

    /**
     * The newest savings run (FR-16), for the carbon-saved card.
     *
     * @return array{co2_saved_kg: string, created_at: string}|null
     */
    public function latestSavingsRun(): ?array
    {
        return $this->pdo->query(
            'SELECT co2_saved_kg, created_at FROM savings_runs ORDER BY created_at DESC, id DESC LIMIT 1'
        )->fetch() ?: null;
    }

    /**
     * kWh drawn on one simulated day: SUM(watts) / 60000, because each reading stands for the
     * minute it is stamped (SimulationRepository::logMinuteReadings).
     */
    public function kwhOfDay(string $day): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(watts), 0) / 60000 FROM energy_readings WHERE sim_time >= ? AND sim_time < ? + INTERVAL 1 DAY'
        );
        $stmt->execute(["$day 00:00:00", "$day 00:00:00"]);
        return (float) $stmt->fetchColumn();
    }

    /** The simulated day (Y-m-d) from sim_state, or null if the simulation is not set up. */
    public function simDay(): ?string
    {
        $time = $this->pdo->query('SELECT sim_time FROM sim_state WHERE id = 1')->fetchColumn();
        return $time === false ? null : substr((string) $time, 0, 10);
    }
}
