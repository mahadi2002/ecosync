<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;

/**
 * Room temperature, CO2 and PM2.5 (SCRUM-123): climate_readings, one row per reading at its simulated time.
 * The value that counts is the latest at or before the clock, and only while it is at most MAX_AGE_MINUTES old.
 */
final class ClimateRepository
{
    public const MAX_AGE_MINUTES = 60;
    /** API and scenario names => the metric stored. */
    public const METRICS = ['temperature_c' => 'TEMPERATURE', 'co2_ppm' => 'CO2', 'pm25' => 'PM25'];

    private readonly PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connection();
    }

    public function record(int $zoneId, string $metric, float $value, string $source, string $simTime): void
    {
        $this->pdo->prepare('INSERT INTO climate_readings (zone_id, metric, value, source, sim_time) VALUES (?, ?, ?, ?, ?)')
            ->execute([$zoneId, $metric, round($value, 1), $source, $simTime]);
    }

    /** By zone name (scenario rows); false when there is no such zone. */
    public function recordByZoneName(string $zone, string $metric, float $value, string $source, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO climate_readings (zone_id, metric, value, source, sim_time)
             SELECT id, ?, ?, ?, ? FROM zones WHERE name = ? ORDER BY site_id LIMIT 1'
        );
        $stmt->execute([$metric, round($value, 1), $source, $simTime, $zone]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Every zone's latest fresh values at $now (Y-m-d H:i:s).
     *
     * @return array<int, array{temperature_c: ?float, co2_ppm: ?int, pm25: ?float, at: ?string}>
     */
    public function latest(string $now): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.zone_id, c.metric, c.value, c.sim_time
             FROM climate_readings c
             JOIN (SELECT zone_id, metric, MAX(sim_time) AS t FROM climate_readings
                   WHERE sim_time <= ? AND sim_time > ? - INTERVAL ' . self::MAX_AGE_MINUTES . ' MINUTE
                   GROUP BY zone_id, metric) m
               ON m.zone_id = c.zone_id AND m.metric = c.metric AND m.t = c.sim_time
             ORDER BY c.id'
        );
        $stmt->execute([$now, $now]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $zone = (int) $r['zone_id'];
            $out[$zone] ??= ['temperature_c' => null, 'co2_ppm' => null, 'pm25' => null, 'at' => null];
            $value = (float) $r['value'];
            match ($r['metric']) {
                'TEMPERATURE' => $out[$zone]['temperature_c'] = $value,
                'CO2' => $out[$zone]['co2_ppm'] = (int) round($value),
                default => $out[$zone]['pm25'] = $value,
            };
            $at = (string) $r['sim_time'];
            if ($out[$zone]['at'] === null || $at > $out[$zone]['at']) {
                $out[$zone]['at'] = $at;
            }
        }
        return $out;
    }
}
