<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use App\Services\SpaceScope;
use PDO;

/**
 * SQL for rooftop solar (SCRUM-124): each site's size, its inverter's readings, and the radiation seen each hour.
 * CR-002: sites() keeps to $scope (the reports of one User); without one, every site.
 */
final class SolarRepository
{
    private PDO $pdo;
    private readonly SpaceScope $scope;

    public function __construct(?PDO $pdo = null, ?SpaceScope $scope = null)
    {
        $this->pdo = $pdo ?? Database::connection();
        $this->scope = $scope ?? SpaceScope::everything();
    }

    /**
     * Every site with its solar settings and the time and watts of its inverter's latest reading.
     *
     * @return list<array{id: int, name: string, created_by: ?int, solar_kw: ?float, solar_since: ?string, battery_kwh: ?float, last_reading_at: ?string, last_reading_watts: ?float}>
     */
    public function sites(): array
    {
        $rows = $this->pdo->query(
            'SELECT s.id, s.name, s.created_by, s.solar_kw, s.solar_since, s.battery_kwh,
                    r.recorded_at AS last_reading_at, r.watts AS last_reading_watts
             FROM sites s
             LEFT JOIN site_solar_readings r ON r.id = (
                 SELECT r2.id FROM site_solar_readings r2 WHERE r2.site_id = s.id ORDER BY r2.recorded_at DESC, r2.id DESC LIMIT 1)
             WHERE ' . $this->scope->sql('s.id') . '
             ORDER BY s.id'
        )->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'name' => (string) $r['name'],
            'created_by' => $r['created_by'] === null ? null : (int) $r['created_by'],
            'solar_kw' => $r['solar_kw'] === null ? null : (float) $r['solar_kw'],
            'solar_since' => $r['solar_since'] === null ? null : (string) $r['solar_since'],
            'battery_kwh' => $r['battery_kwh'] === null ? null : (float) $r['battery_kwh'],
            'last_reading_at' => $r['last_reading_at'] === null ? null : (string) $r['last_reading_at'],
            'last_reading_watts' => $r['last_reading_watts'] === null ? null : (float) $r['last_reading_watts'],
        ], $rows);
    }

    /**
     * New panels count from now on (the place's own real clock); another size of panels it already had keeps their start. The
     * UIU building replays a simulated day, so its panels have no start.
     */
    public function setSolar(int $siteId, ?float $solarKw, ?float $batteryKwh): void
    {
        $since = $siteId === (new SiteRepository($this->pdo))->defaultSiteId() ? null : (new ClockRepository($this->pdo))->ofSite($siteId);
        $this->pdo->prepare( // MySQL sets from left to right: solar_since sees the old size
            'UPDATE sites SET solar_since = CASE WHEN ? IS NULL THEN NULL WHEN solar_kw IS NULL THEN ? ELSE solar_since END, solar_kw = ?, battery_kwh = ? WHERE id = ?'
        )->execute([$solarKw, $since, $solarKw, $batteryKwh, $siteId]);
    }

    /**
     * The site a sensor key's device or zone belongs to.
     *
     * @return array{id: int, name: string, solar_kw: ?float}|null
     */
    public function siteOfSensor(?int $deviceId, ?int $zoneId): ?array
    {
        $stmt = $deviceId !== null
            ? $this->pdo->prepare('SELECT s.id, s.name, s.solar_kw FROM devices d JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id WHERE d.id = ?')
            : $this->pdo->prepare('SELECT s.id, s.name, s.solar_kw FROM zones z JOIN sites s ON s.id = z.site_id WHERE z.id = ?');
        $stmt->execute([$deviceId ?? $zoneId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'solar_kw' => $row['solar_kw'] === null ? null : (float) $row['solar_kw'],
        ];
    }

    /** One inverter reading; a second reading for the same second replaces the first. */
    public function storeReading(int $siteId, float $watts, string $recordedAt): void
    {
        $this->pdo->prepare(
            'INSERT INTO site_solar_readings (site_id, watts, recorded_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE watts = VALUES(watts)'
        )->execute([$siteId, $watts, $recordedAt]);
    }

    /** @return list<array{at: string, watts: float}> oldest first */
    public function readings(int $siteId, string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT recorded_at, watts FROM site_solar_readings
             WHERE site_id = ? AND recorded_at BETWEEN ? AND ? ORDER BY recorded_at, id'
        );
        $stmt->execute([$siteId, $from, $to]);
        return array_map(
            static fn (array $r): array => ['at' => (string) $r['recorded_at'], 'watts' => (float) $r['watts']],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return list<int> the sites with at least one inverter reading from $from to $to */
    public function sitesWithReadings(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare('SELECT DISTINCT site_id FROM site_solar_readings WHERE recorded_at BETWEEN ? AND ?');
        $stmt->execute([$from, $to]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Each site's energy use per hour from device_energy_hours (the readings added up per
     * hour, the same as every report).
     *
     * @param list<int> $siteIds only these sites are read
     * @return array<int, array<string, float>> site id => "Y-m-d H:00:00" => kWh
     */
    public function loadKwhByHour(string $from, string $to, array $siteIds): array
    {
        if ($siteIds === []) {
            return [];
        }
        $in = implode(', ', array_map('intval', $siteIds));
        $stmt = $this->pdo->prepare(
            "SELECT z.site_id, e.hour_start, SUM(e.watt_minutes) / 60000 AS kwh
             FROM device_energy_hours e
             JOIN devices d ON d.id = e.device_id
             JOIN zones z ON z.id = d.zone_id
             WHERE e.hour_start BETWEEN ? AND ? AND z.site_id IN ($in)
             GROUP BY z.site_id, e.hour_start"
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']][(string) $r['hour_start']] = (float) $r['kwh'];
        }
        return $out;
    }

    /**
     * Each site's load now: the rated watts of its devices that are ON (the dashboard's Active load),
     * and whether every one of them has a sensor that reported since $sensorSince.
     *
     * @return array<int, array{watts: int, all_measured: bool}>
     */
    public function loadNow(string $sensorSince): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT z.site_id, SUM(d.rated_watt) AS watts,
                    SUM(d.sensor_seen_at IS NULL OR d.sensor_seen_at < ?) AS estimated
             FROM devices d JOIN zones z ON z.id = d.zone_id
             WHERE d.state = 'ON'
             GROUP BY z.site_id"
        );
        $stmt->execute([$sensorSince]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['site_id']] = ['watts' => (int) $r['watts'], 'all_measured' => (int) $r['estimated'] === 0];
        }
        return $out;
    }

    /** @return array<string, array{w_m2: float, minutes: int}> "Y-m-d H:00:00" => radiation */
    public function radiationHours(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare('SELECT hour_start, w_m2, minutes FROM solar_radiation_hours WHERE hour_start BETWEEN ? AND ? ORDER BY hour_start');
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['hour_start']] = ['w_m2' => (float) $r['w_m2'], 'minutes' => (int) $r['minutes']];
        }
        return $out;
    }

    /**
     * Saves the radiation of some hours of one simulated day and removes that day's later hours, so a
     * clock that was reset to an earlier time leaves no hours it has not passed again.
     *
     * @param array<string, array{w_m2: float, minutes: int}> $hours "Y-m-d H:00:00" => radiation, all on $day
     */
    public function saveRadiation(string $day, string $lastHour, array $hours, string $source): void
    {
        $this->pdo->prepare('DELETE FROM solar_radiation_hours WHERE hour_start > ? AND hour_start <= ?')
            ->execute([$lastHour, "$day 23:00:00"]);
        $upsert = $this->pdo->prepare(
            'INSERT INTO solar_radiation_hours (hour_start, w_m2, minutes, source) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE w_m2 = VALUES(w_m2), minutes = VALUES(minutes), source = VALUES(source)'
        );
        foreach ($hours as $hour => $r) {
            $upsert->execute([$hour, round(max(0.0, min(9999.0, $r['w_m2'])), 1), max(1, min(60, $r['minutes'])), $source]);
        }
    }
}
