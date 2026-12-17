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
     * @return array{baseline_kwh: string, automated_kwh: string, co2_saved_kg: string, bdt_saved: string, created_at: string}|null
     */
    public function latestSavingsRun(): ?array
    {
        return $this->pdo->query(
            'SELECT baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, created_at FROM savings_runs ORDER BY created_at DESC, id DESC LIMIT 1'
        )->fetch() ?: null;
    }
}
