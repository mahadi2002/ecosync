<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for the weekly report (SCRUM-92). Every date is a bound value; the week is Monday 00:00 to Sunday 23:59:59. */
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

    /** Savings runs stored in the week, by their created_at. */
    public function countSavingsRuns(string $from, string $to): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM savings_runs WHERE created_at BETWEEN ? AND ?');
        $stmt->execute([$from, $to]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed>|null the newest savings run stored in the week (a row shaped like SavingsRepository::findRun) */
    public function latestSavingsRun(string $from, string $to): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.created_at
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id
             WHERE r.created_at BETWEEN ? AND ? ORDER BY r.created_at DESC, r.id DESC LIMIT 1'
        );
        $stmt->execute([$from, $to]);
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
