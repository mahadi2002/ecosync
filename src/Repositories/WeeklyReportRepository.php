<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Simulation\PlaceClock;
use App\Services\SpaceScope;
use PDO;

/**
 * SQL for the weekly report (SCRUM-92) and the monthly report built on it (SCRUM-111). Every date is a
 * bound value; a range runs from its first day 00:00 to its last day 23:59:59.
 */
class WeeklyReportRepository
{
    private readonly SpaceScope $scope;

    /** CR-002: $scope keeps every figure to one User's Spaces; without one, every site. */
    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
    }

    /** @return array<string, float> "Y-m-d" => kWh, only for days that have readings (from device_energy_hours, the readings per hour) */
    public function kwhByDay(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DATE(h.hour_start) AS day, SUM(h.watt_minutes) / 60000 AS kwh
             FROM device_energy_hours h JOIN devices d ON d.id = h.device_id JOIN zones z ON z.id = d.zone_id
             WHERE h.hour_start BETWEEN ? AND ? AND ' . $this->scope->sql('z.site_id') . ' GROUP BY DATE(h.hour_start)'
        );
        $stmt->execute([$from, $to]);
        $days = [];
        foreach ($stmt->fetchAll() as $row) {
            $days[(string) $row['day']] = (float) $row['kwh'];
        }
        return $days;
    }

    /**
     * The same per place and hour, for what it costs.
     *
     * @return array<int, array<string, array<int, float>>> site id => "Y-m-d" => hour of the day => kWh
     */
    public function kwhBySiteDayAndHour(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.site_id, DATE(h.hour_start) AS day, HOUR(h.hour_start) AS hour, SUM(h.watt_minutes) / 60000 AS kwh
             FROM device_energy_hours h JOIN devices d ON d.id = h.device_id JOIN zones z ON z.id = d.zone_id
             WHERE h.hour_start BETWEEN ? AND ? AND ' . $this->scope->sql('z.site_id') . ' GROUP BY z.site_id, DATE(h.hour_start), HOUR(h.hour_start)'
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['site_id']][(string) $row['day']][(int) $row['hour']] = (float) $row['kwh'];
        }
        return $out;
    }

    /**
     * kWh per device in the range (SCRUM-111), biggest first, with what the report needs to say
     * whether it was measured or estimated. Only devices with readings in the range.
     *
     * @return list<array{device_id: int, zone_id: int, room: string, floor: string, place: string, name: string, category: string, rated_watt: int, watt_source: string, sensor_seen_at: ?string, real_clock: bool, kwh: float}>
     */
    public function kwhByDevice(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.id, d.zone_id, z.name AS room, z.floor, s.name AS place, d.name, d.category, d.rated_watt, d.watt_source, d.sensor_seen_at, MAX(' . PlaceClock::idSql('z.site_id') . ' = ' . PlaceClock::REAL . ') AS real_clock,
                    SUM(h.watt_minutes) / 60000 AS kwh
             FROM device_energy_hours h JOIN devices d ON d.id = h.device_id JOIN zones z ON z.id = d.zone_id JOIN sites s ON s.id = z.site_id
             WHERE h.hour_start BETWEEN ? AND ? AND ' . $this->scope->sql('z.site_id') . '
             GROUP BY d.id, d.zone_id, z.name, z.floor, s.name, d.name, d.category, d.rated_watt, d.watt_source, d.sensor_seen_at
             ORDER BY kwh DESC, d.id ASC'
        );
        $stmt->execute([$from, $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'device_id' => (int) $row['id'],
                'zone_id' => (int) $row['zone_id'],
                'room' => (string) $row['room'],
                'floor' => (string) $row['floor'],
                'place' => (string) $row['place'],
                'name' => (string) $row['name'],
                'category' => (string) $row['category'],
                'rated_watt' => (int) $row['rated_watt'],
                'watt_source' => (string) $row['watt_source'],
                'sensor_seen_at' => $row['sensor_seen_at'] === null ? null : (string) $row['sensor_seen_at'],
                'real_clock' => (int) $row['real_clock'] === 1,
                'kwh' => (float) $row['kwh'],
            ];
        }
        return $out;
    }

    /** @return array<string, mixed>|null the newest savings run of all time (a row shaped like SavingsRepository::findRun) */
    public function latestSavingsRun(): ?array
    {
        if (!$this->scope->isOperator()) {
            return null; // the savings run replays the UIU scenario day: the UIU Space's figure only
        }
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.scenario_id, c.name AS scenario_name, r.baseline_kwh, r.automated_kwh,
                    r.co2_saved_kg, r.bdt_saved, r.by_rule, r.price_note, r.created_at, ' . SavingsRepository::PAUSE_RULES_SQL . ' AS pause_rules
             FROM savings_runs r JOIN scenarios c ON c.id = r.scenario_id
             ORDER BY r.created_at DESC, r.id DESC LIMIT 1'
        );
        $stmt->execute();
        return $stmt->fetch() ?: null;
    }

    /** @return array<string, int> alert type => count, for alerts whose sim_time is in the week */
    public function alertCountsByType(string $from, string $to): array
    {
        $inScope = '(' . $this->scope->sql('z.site_id') . ($this->scope->isOperator() ? ' OR a.device_id IS NULL' : '') . ')';
        $stmt = $this->pdo->prepare(
            'SELECT a.type, COUNT(*) AS n FROM alerts a
             LEFT JOIN devices d ON d.id = a.device_id LEFT JOIN zones z ON z.id = d.zone_id
             WHERE a.sim_time BETWEEN ? AND ? AND ' . $inScope . ' GROUP BY a.type'
        );
        $stmt->execute([$from, $to]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(string) $row['type']] = (int) $row['n'];
        }
        return $counts;
    }
}
