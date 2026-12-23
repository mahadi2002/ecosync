<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * site_energy_minutes (CR-003): one row per place per simulated minute with where its power came
 * from and went to (EnergyFlow::minute), and the places' solar, battery and grid settings.
 */
final class EnergyFlowRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Every place with its energy settings.
     *
     * @return list<array{id: int, name: string, created_by: ?int, solar_kw: float, battery_kwh: float, exports: bool, peak_limit_kw: ?float}>
     */
    public function sites(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, name, created_by, solar_kw, battery_kwh, exports_to_grid, peak_grid_limit_kw FROM sites WHERE parked_for IS NULL ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
            'solar_kw' => $r['solar_kw'] === null ? 0.0 : (float) $r['solar_kw'],
            'battery_kwh' => $r['battery_kwh'] === null ? 0.0 : (float) $r['battery_kwh'],
            'exports' => (bool) $r['exports_to_grid'],
            'peak_limit_kw' => $r['peak_grid_limit_kw'] === null ? null : (float) $r['peak_grid_limit_kw'],
        ], $rows);
    }

    /**
     * Each place's load per minute: the watts of the minute's energy_readings (one per device that
     * is on, every minute), summed by place.
     *
     * @return array<int, array<int, float>> site id => minute of the day => watts
     */
    public function loadByMinute(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.site_id, TIME_TO_SEC(TIME(r.sim_time)) DIV 60 AS minute, SUM(r.watts) AS watts
             FROM energy_readings r
             JOIN devices d ON d.id = r.device_id
             JOIN zones z ON z.id = d.zone_id
             WHERE r.sim_time BETWEEN ? AND ? AND SECOND(r.sim_time) = 0
             GROUP BY z.site_id, minute'
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']][(int) $r['minute']] = (float) $r['watts'];
        }
        return $out;
    }

    /**
     * The watts of a place's devices that are on now: each one's latest reading of the day, else its rated watts,
     * as the clock would write them for the next minute (SimulationRepository::logMinuteReadings).
     */
    public function loadNow(int $siteId, string $dayStart, string $now): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(COALESCE((SELECT r.watts FROM energy_readings r
                 WHERE r.device_id = d.id AND r.sim_time BETWEEN ? AND ? ORDER BY r.sim_time DESC, r.id DESC LIMIT 1), d.rated_watt)), 0)
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.state = 'ON'"
        );
        $stmt->execute([$dayStart, $now, $siteId]);
        return (float) $stmt->fetchColumn();
    }

    /** The battery charge (Wh) at the latest minute before $before on the same day, or null for none yet. */
    public function lastSoc(int $siteId, string $dayStart, string $before): ?float
    {
        $stmt = $this->pdo->prepare(
            'SELECT soc_wh FROM site_energy_minutes WHERE site_id = ? AND minute_at >= ? AND minute_at < ?
             ORDER BY minute_at DESC LIMIT 1'
        );
        $stmt->execute([$siteId, $dayStart, $before]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (float) $v;
    }

    /** @param list<array{site_id: int, minute_at: string, flow: array<string, float>, peak: bool}> $rows */
    public function save(array $rows): void
    {
        foreach (array_chunk($rows, 200) as $chunk) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO site_energy_minutes
                    (site_id, minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak)
                 VALUES ' . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')) . '
                 ON DUPLICATE KEY UPDATE solar_w = VALUES(solar_w), load_w = VALUES(load_w), solar_used_w = VALUES(solar_used_w),
                    charge_w = VALUES(charge_w), discharge_w = VALUES(discharge_w), export_w = VALUES(export_w),
                    curtailed_w = VALUES(curtailed_w), import_w = VALUES(import_w), soc_wh = VALUES(soc_wh), peak = VALUES(peak)'
            );
            // Every value bound with its type: native prepares turn a stray bool into '' (a strict-mode error).
            $i = 1;
            foreach ($chunk as $r) {
                $f = $r['flow'];
                $stmt->bindValue($i++, (int) $r['site_id'], PDO::PARAM_INT);
                $stmt->bindValue($i++, (string) $r['minute_at']);
                foreach (['solar_w', 'load_w', 'solar_used_w', 'charge_w', 'discharge_w', 'export_w', 'curtailed_w', 'import_w', 'soc_wh'] as $key) {
                    $stmt->bindValue($i++, number_format((float) $f[$key], 1, '.', ''));
                }
                $stmt->bindValue($i++, $r['peak'] === true ? 1 : 0, PDO::PARAM_INT);
            }
            $stmt->execute();
        }
    }

    public function clearDay(string $dayStart, string $dayEnd): void
    {
        $this->pdo->prepare('DELETE FROM site_energy_minutes WHERE minute_at BETWEEN ? AND ?')->execute([$dayStart, $dayEnd]);
    }

    /**
     * The minutes of a day up to $to, for one place.
     *
     * @return list<array<string, mixed>>
     */
    public function minutes(int $siteId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak
             FROM site_energy_minutes WHERE site_id = ? AND minute_at BETWEEN ? AND ? ORDER BY minute_at'
        );
        $stmt->execute([$siteId, $from, $to]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * The latest minute at or before $now on the same day, for every place that has one.
     *
     * @return array<int, array<string, mixed>> site id => row
     */
    public function latest(string $dayStart, string $now): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.* FROM site_energy_minutes m
             JOIN (SELECT site_id, MAX(minute_at) AS at FROM site_energy_minutes WHERE minute_at BETWEEN ? AND ? GROUP BY site_id) l
               ON l.site_id = m.site_id AND l.at = m.minute_at'
        );
        $stmt->execute([$dayStart, $now]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']] = $r;
        }
        return $out;
    }

    /**
     * EV chargers with their place, state, rated watts and whether a rule made the last change.
     *
     * @return list<array{id: int, site_id: int, zone_id: int, state: string, rated_watt: float}>
     */
    public function chargers(): array
    {
        $rows = $this->pdo->query(
            "SELECT d.id, z.site_id, d.zone_id, d.state, d.rated_watt
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE d.category = 'EV_CHARGER' ORDER BY d.id"
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'site_id' => (int) $r['site_id'], 'zone_id' => (int) $r['zone_id'],
            'state' => (string) $r['state'], 'rated_watt' => (float) $r['rated_watt'],
        ], $rows);
    }

    /** @return array<int, list<int>> site id => zone ids */
    public function zonesBySite(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT id, site_id FROM zones ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']][] = (int) $r['id'];
        }
        return $out;
    }
}
