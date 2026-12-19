<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * SQL for the weekly report (SCRUM-92) and the monthly report built on it (SCRUM-111). Every date is a
 * bound value; a range runs from its first day 00:00 to its last day 23:59:59.
 */
class WeeklyReportRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, float> "Y-m-d" => kWh, only for days that have readings (kWh = SUM(watts) / 60000) */
    public function kwhByDay(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DATE(sim_time) AS day, SUM(watts) / 60000 AS kwh
             FROM energy_readings WHERE sim_time BETWEEN ? AND ? GROUP BY DATE(sim_time)'
        );
        $stmt->execute([$from, $to]);
        $days = [];
        foreach ($stmt->fetchAll() as $row) {
            $days[(string) $row['day']] = (float) $row['kwh'];
        }
        return $days;
    }

    /**
     * kWh per device in the range (SCRUM-111), biggest first, with what the report needs to say
     * whether it was measured or estimated. Only devices with readings in the range.
     *
     * @return list<array{device_id: int, name: string, category: string, rated_watt: int, watt_source: string, sensor_seen_at: ?string, kwh: float}>
     */
    public function kwhByDevice(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.name, d.category, d.rated_watt, d.watt_source, d.sensor_seen_at, SUM(r.watts) / 60000 AS kwh
             FROM energy_readings r JOIN devices d ON d.id = r.device_id
             WHERE r.sim_time BETWEEN ? AND ?
             GROUP BY d.id, d.name, d.category, d.rated_watt, d.watt_source, d.sensor_seen_at
             ORDER BY kwh DESC, d.id ASC'
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'device_id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'category' => (string) $row['category'],
                'rated_watt' => (int) $row['rated_watt'],
                'watt_source' => (string) $row['watt_source'],
                'sensor_seen_at' => $row['sensor_seen_at'] === null ? null : (string) $row['sensor_seen_at'],
                'kwh' => (float) $row['kwh'],
            ];
        }
        return $out;
    }

    /** @return array<string, mixed>|null the newest savings run of all time (a row shaped like SavingsRepository::findRun) */
    public function latestSavingsRun(): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.created_at
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id
             ORDER BY r.created_at DESC, r.id DESC LIMIT 1'
        );
        $stmt->execute();
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, int> alert type => count, for alerts whose sim_time is in the week */
    public function alertCountsByType(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare('SELECT type, COUNT(*) AS n FROM alerts WHERE sim_time BETWEEN ? AND ? GROUP BY type');
        $stmt->execute([$from, $to]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(string) $row['type']] = (int) $row['n'];
        }
        return $counts;
    }
}
