<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Devices\EnergyBasis;
use App\Services\SpaceScope;
use App\Simulation\PlaceClock;
use PDO;

/**
 * site_energy_minutes (CR-003): one row per place per simulated minute with where its power came
 * from and went to (EnergyFlow::minute), and the places' solar, battery and grid settings.
 */
final class EnergyFlowRepository
{
    /** @param PlaceClock|null $clock sites() and clearDay() keep to the places on this clock (CR-007); null: every place */
    public function __construct(private readonly PDO $pdo, private readonly ?PlaceClock $clock = null)
    {
    }

    /**
     * Every place with its energy settings.
     *
     * @return list<array{id: int, name: string, created_by: ?int, solar_kw: float, battery_kwh: float, exports: bool, peak_limit_kw: ?float, power_cut_since: ?string, is_default: bool}>
     */
    public function sites(): array
    {
        $rows = $this->pdo->query(
            'SELECT id, name, created_by, solar_kw, battery_kwh, exports_to_grid, peak_grid_limit_kw, power_cut_since, id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default
             FROM sites WHERE parked_for IS NULL AND ' . ($this->clock?->places('id') ?? '1 = 1') . ' ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
            'solar_kw' => $r['solar_kw'] === null ? 0.0 : (float) $r['solar_kw'],
            'battery_kwh' => $r['battery_kwh'] === null ? 0.0 : (float) $r['battery_kwh'],
            'exports' => (bool) $r['exports_to_grid'],
            'peak_limit_kw' => $r['peak_grid_limit_kw'] === null ? null : (float) $r['peak_grid_limit_kw'],
            'power_cut_since' => $r['power_cut_since'] === null ? null : (string) $r['power_cut_since'],
            'is_default' => (bool) $r['is_default'],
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
     * as the clock wrote them for this minute (SimulationRepository::logMinuteReadings; on the real clock watts that the
     * owner has just corrected count from its next minute). In live mode a device
     * whose meter has not reported since $silentSince counts nothing; null in the simulated day.
     */
    public function loadNow(int $siteId, string $dayStart, string $now, ?string $silentSince = null): float
    {
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(COALESCE((SELECT r.watts FROM energy_readings r
                 WHERE r.device_id = d.id AND r.sim_time BETWEEN ? AND ? ORDER BY r.sim_time DESC, r.id DESC LIMIT 1), d.rated_watt)), 0)
             FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ? AND d.state = 'ON' AND (? IS NULL OR d.sensor_seen_at IS NULL OR d.sensor_seen_at >= ?)"
        );
        $stmt->execute([$dayStart, $now, $siteId, $silentSince, $silentSince]);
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
                    (site_id, minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak, grid_down, unserved_w)
                 VALUES ' . implode(', ', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')) . '
                 ON DUPLICATE KEY UPDATE solar_w = VALUES(solar_w), load_w = VALUES(load_w), solar_used_w = VALUES(solar_used_w),
                    charge_w = VALUES(charge_w), discharge_w = VALUES(discharge_w), export_w = VALUES(export_w),
                    curtailed_w = VALUES(curtailed_w), import_w = VALUES(import_w), soc_wh = VALUES(soc_wh), peak = VALUES(peak),
                    grid_down = VALUES(grid_down), unserved_w = VALUES(unserved_w)'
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
                $stmt->bindValue($i++, isset($f['unserved_w']) ? 1 : 0, PDO::PARAM_INT); // only PowerCut::minute() has it
                $stmt->bindValue($i++, number_format((float) ($f['unserved_w'] ?? 0), 1, '.', ''));
            }
            $stmt->execute();
        }
    }

    public function clearDay(string $dayStart, string $dayEnd): void
    {
        $this->pdo->prepare('DELETE FROM site_energy_minutes WHERE minute_at BETWEEN ? AND ? AND ' . ($this->clock?->places('site_id') ?? '1 = 1'))->execute([$dayStart, $dayEnd]);
    }

    /**
     * The minutes of a day up to $to, for one place.
     *
     * @return list<array<string, mixed>>
     */
    public function minutes(int $siteId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT minute_at, solar_w, load_w, solar_used_w, charge_w, discharge_w, export_w, curtailed_w, import_w, soc_wh, peak, grid_down, unserved_w
             FROM site_energy_minutes WHERE site_id = ? AND minute_at BETWEEN ? AND ? ORDER BY minute_at'
        );
        $stmt->execute([$siteId, $from, $to]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * The places' power together over a day, averaged per step: [step of the day, kW in use, kW of it straight from solar].
     *
     * @param list<int> $siteIds
     * @return list<array{int, float, float}>
     */
    public function curve(array $siteIds, string $from, string $to, int $stepMinutes): array
    {
        if ($siteIds === []) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT step, SUM(load_w) AS load_w, SUM(used_w) AS used_w FROM (
                 SELECT site_id, TIME_TO_SEC(TIME(minute_at)) DIV ? AS step, AVG(load_w) AS load_w, AVG(solar_used_w) AS used_w
                 FROM site_energy_minutes WHERE site_id IN (' . implode(', ', array_fill(0, count($siteIds), '?')) . ') AND minute_at BETWEEN ? AND ?
                 GROUP BY site_id, step) s
             GROUP BY step ORDER BY step'
        );
        $stmt->execute([$stepMinutes * 60, ...$siteIds, $from, $to]);
        return array_map(
            static fn (array $r): array => [(int) $r['step'], round((float) $r['load_w'] / 1000, 3), round((float) $r['used_w'] / 1000, 3)],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * Each place's days added up from its minutes, for EnergyFlow::fromSums (grid_in: see EnergyFlow::gridChargeW).
     *
     * @return list<array{site_id: int, day: string, peak_import_w: float,
     *     sums: array{solar: float, load: float, used: float, in: float, grid_in: float, out: float, export: float, import: float, import_peak: float, used_peak: float}}>
     */
    public function daySums(string $from, string $to, SpaceScope $scope): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.site_id, DATE(m.minute_at) AS day, SUM(m.solar_w) AS solar, SUM(m.load_w) AS `load`, SUM(m.solar_used_w) AS used,
                    SUM(m.charge_w) AS charged, SUM(m.discharge_w) AS discharged, SUM(m.export_w) AS sold, SUM(m.import_w) AS bought,
                    SUM(IF(m.charge_w - GREATEST(0, m.solar_w - m.solar_used_w - m.export_w - m.curtailed_w) > 0.5,
                           m.charge_w - GREATEST(0, m.solar_w - m.solar_used_w - m.export_w - m.curtailed_w), 0)) AS grid_in,
                    SUM(IF(m.peak = 1, m.import_w, 0)) AS import_peak, SUM(IF(m.peak = 1, m.solar_used_w, 0)) AS used_peak, MAX(IF(m.peak = 1, m.import_w, 0)) AS peak_import_w
             FROM site_energy_minutes m
             WHERE m.minute_at BETWEEN ? AND ? AND ' . $scope->sql('m.site_id') . '
             GROUP BY m.site_id, DATE(m.minute_at) ORDER BY m.site_id, day'
        );
        $stmt->execute([$from, $to]);
        return array_map(static fn (array $r): array => [
            'site_id' => (int) $r['site_id'],
            'day' => (string) $r['day'],
            'peak_import_w' => (float) $r['peak_import_w'],
            'sums' => [
                'solar' => (float) $r['solar'], 'load' => (float) $r['load'], 'used' => (float) $r['used'], 'in' => (float) $r['charged'],
                'grid_in' => (float) $r['grid_in'], 'out' => (float) $r['discharged'], 'export' => (float) $r['sold'],
                'import' => (float) $r['bought'], 'import_peak' => (float) $r['import_peak'],
                'used_peak' => (float) $r['used_peak'],
            ],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * The places' own inverter readings between two times, oldest first.
     *
     * @return array<int, list<array{at: string, watts: float}>> site id => readings
     */
    public function solarReadings(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT site_id, recorded_at, watts FROM site_solar_readings
             WHERE site_id IN (SELECT id FROM sites) AND recorded_at BETWEEN ? AND ? ORDER BY site_id, recorded_at, id'
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']][] = ['at' => (string) $r['recorded_at'], 'watts' => (float) $r['watts']];
        }
        return $out;
    }

    /** Whether the solar watts of a recorded minute came from the place's own inverter: one of the readings that counted at that minute (EnergyRecorder). */
    public function solarMeasured(int $siteId, string $minuteAt, float $solarW): bool
    {
        $end = strtotime(substr($minuteAt, 0, 16) . ':59');
        $stmt = $this->pdo->prepare('SELECT 1 FROM site_solar_readings WHERE site_id = ? AND recorded_at > ? AND recorded_at <= ? AND ABS(watts - ?) < 0.05 LIMIT 1');
        $stmt->execute([$siteId, date('Y-m-d H:i:s', $end - EnergyBasis::WINDOW_MINUTES * 60), date('Y-m-d H:i:s', $end), $solarW]);
        return $stmt->fetchColumn() !== false;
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
