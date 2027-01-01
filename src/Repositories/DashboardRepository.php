<?php
declare(strict_types=1);

namespace App\Repositories;

use App\AppMode;
use App\Simulation\PlaceClock;
use App\Services\SpaceScope;
use DateTimeImmutable;
use PDO;

/**
 * Read-only queries behind GET /api/dashboard.php (FR-07, FR-08, FR-09). CR-002: every query about rooms,
 * devices and readings keeps to $scope, the viewer's Spaces; with no scope (the public Eco Board, the jobs)
 * every site counts.
 *
 * CR-007: rooms, devices and readings are read at the time of their own place. simTime() is the clock the viewer's
 * pages show, UIU's for whoever has the building among their places.
 */
class DashboardRepository
{
    private readonly SpaceScope $scope;
    private readonly ClockRepository $clocks;
    private ?PlaceClock $clock = null;

    public function __construct(private readonly PDO $pdo, ?SpaceScope $scope = null)
    {
        $this->scope = $scope ?? SpaceScope::everything();
        $this->clocks = new ClockRepository($pdo);
    }

    /** The clock the viewer's pages show (ClockRepository::forScope). */
    public function clock(): PlaceClock
    {
        return $this->clock ??= $this->clocks->forScope($this->scope);
    }

    /** The time in the viewer's other places when they have UIU and another one, else null: those run on the real clock. */
    public function otherTime(): ?string
    {
        return $this->clocks->hasBoth($this->scope) ? $this->clocks->time(PlaceClock::real()) : null;
    }

    /**
     * Every zone, by site, floor (bottom up), unit and name, with the names of its site, floor and
     * unit (SCRUM-110). occupied is read the way the simulation reads it: the latest
     * occupancy_log row (scenario or QR) at or before the time in its place, and empty if there is
     * none. Only without a sim_state row does zones.occupied count.
     *
     * @return list<array<string, mixed>>
     */
    public function zones(): array
    {
        return $this->pdo->query(
            'SELECT z.id, z.name, z.floor, z.type,
                    CASE WHEN s.id IS NULL THEN z.occupied
                         ELSE COALESCE((SELECT o.occupied FROM occupancy_log o
                                        WHERE o.zone_id = z.id AND o.sim_time <= s.sim_time
                                        ORDER BY o.sim_time DESC, o.id DESC LIMIT 1), 0)
                    END AS occupied,
                    z.site_id, st.name AS site_name, st.type_label AS site_type_label, f.id AS floor_id, f.label AS floor_name,
                    z.unit_id, u.name AS unit_name, ' . PlaceClock::idSql('z.site_id') . ' AS clock_id
             FROM zones z
             LEFT JOIN sim_state s ON s.id = ' . PlaceClock::idSql('z.site_id') . '
             LEFT JOIN sites st ON st.id = z.site_id
             LEFT JOIN units u ON u.id = z.unit_id
             LEFT JOIN floors f ON f.id = u.floor_id
             WHERE ' . $this->scope->sql('z.site_id') . '
             ORDER BY z.site_id, f.sort_order, f.label, u.name, z.name, z.id'
        )->fetchAll();
    }

    /** How many rooms have people data: from the simulated day, a check-in or a sensor. The others follow a timetable. */
    public function countedZones(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(DISTINCT o.zone_id) FROM occupancy_log o JOIN zones z ON z.id = o.zone_id WHERE ' . $this->scope->sql('z.site_id'))->fetchColumn();
    }

    /**
     * SCRUM-129: for each site, who created it and whether it is the default site (UIU campus), so
     * the dashboard can tell which rooms' devices the viewer may switch (DeviceToggleService).
     *
     * @return array<int, array{created_by: ?int, is_default: bool}> site id => access
     */
    public function siteAccess(): array
    {
        $rows = $this->pdo->query('SELECT id, created_by, id = ' . SiteRepository::DEFAULT_SITE_SQL . ' AS is_default FROM sites')->fetchAll();
        $access = [];
        foreach ($rows as $row) {
            $access[(int) $row['id']] = [
                'created_by' => $row['created_by'] === null ? null : (int) $row['created_by'],
                'is_default' => (int) $row['is_default'] === 1,
            ];
        }
        return $access;
    }

    /**
     * Every device, by zone and name. now_watts is what it draws while it is ON: its latest reading of the
     * day, else its rated watts, as in the energy flow (EnergyFlowRepository::loadNow).
     *
     * @return list<array<string, mixed>>
     */
    public function devices(): array
    {
        return $this->pdo->query(
            'SELECT d.id, d.zone_id, d.name, d.category, d.rated_watt, d.watt_source, d.priority, d.safety_critical, d.state,
                    d.override_until, d.active_hours, d.energy_kwh, d.sensor_seen_at,
                    s.sim_time AS place_time, ' . PlaceClock::idSql('z.site_id') . ' AS clock_id,
                    ROUND(COALESCE(IF(d.state = \'ON\', (SELECT r.watts FROM energy_readings r
                        WHERE r.device_id = d.id AND r.sim_time BETWEEN DATE(s.sim_time) AND s.sim_time
                        ORDER BY r.sim_time DESC, r.id DESC LIMIT 1), NULL), d.rated_watt)) AS now_watts
             FROM devices d JOIN zones z ON z.id = d.zone_id LEFT JOIN sim_state s ON s.id = ' . PlaceClock::idSql('z.site_id') . '
             WHERE ' . $this->scope->sql('z.site_id') . '
             ORDER BY d.zone_id, d.name, d.id'
        )->fetchAll();
    }

    /**
     * What the real meters of these devices say today, on the real clock (J3-1).
     *
     * @param array<int, ?string> $seen device id => sensor_seen_at
     * @return array<int, array{watts: ?float, last_at: string, silent: bool, kwh_today: float}|null>
     */
    public function meters(array $seen, DateTimeImmutable $now): array
    {
        return (new MeterRepository($this->pdo))->today($seen, $now);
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
     * @return array{baseline_kwh: string, automated_kwh: string, co2_saved_kg: string, bdt_saved: string, by_rule: string|null, price_note: string|null, created_at: string, pause_rules: string|null}|null
     */
    public function latestSavingsRun(): ?array
    {
        if (!$this->scope->isOperator()) {
            return null; // CR-002: the savings run replays the UIU scenario day, so it is the UIU Space's figure
        }
        return $this->pdo->query(
            'SELECT baseline_kwh, automated_kwh, co2_saved_kg, bdt_saved, by_rule, price_note, created_at, ' . SavingsRepository::PAUSE_RULES_SQL . ' AS pause_rules FROM savings_runs ORDER BY created_at DESC, id DESC LIMIT 1'
        )->fetch() ?: null;
    }

    /**
     * kWh drawn on one day: SUM(watts) / 60000, because each reading stands for the
     * minute it is stamped (SimulationRepository::logMinuteReadings). $clock: only the viewer's
     * places on that clock, so that UIU's simulated day and another place's real day are never one sum (CR-007).
     */
    public function kwhOfDay(string $day, ?PlaceClock $clock = null): float
    {
        $stmt = $this->pdo->prepare($this->scope->isEverything() && $clock === null
            ? 'SELECT COALESCE(SUM(watts), 0) / 60000 FROM energy_readings WHERE sim_time >= ? AND sim_time < ? + INTERVAL 1 DAY'
            : 'SELECT COALESCE(SUM(r.watts), 0) / 60000 FROM energy_readings r
               JOIN devices d ON d.id = r.device_id JOIN zones z ON z.id = d.zone_id
               WHERE r.sim_time >= ? AND r.sim_time < ? + INTERVAL 1 DAY AND ' . $this->scope->sql('z.site_id') . ($clock === null ? '' : ' AND ' . $clock->places('z.site_id')));
        $stmt->execute(["$day 00:00:00", "$day 00:00:00"]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * The place's average power in each quarter hour between two times on one day (from included, to
     * excluded), for the Eco Board's load curve. Each reading stands for its minute, so a quarter's
     * average kW is SUM(watts) / minutes with readings / 1000; quarters with no readings are left out.
     *
     * @return list<array{t: string, kw: float}> t is "HH:MM", the start of the quarter, in time order
     */
    public function loadByQuarterHour(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT CONCAT(LPAD(HOUR(m.sim_time), 2, '0'), ':', LPAD(FLOOR(MINUTE(m.sim_time) / 15) * 15, 2, '0')) AS t,
                    AVG(m.watts) / 1000 AS kw
             FROM (SELECT r.sim_time, SUM(r.watts) AS watts FROM energy_readings r
                   JOIN devices d ON d.id = r.device_id JOIN zones z ON z.id = d.zone_id
                   WHERE r.sim_time >= ? AND r.sim_time < ? AND " . $this->scope->sql('z.site_id') . '
                   GROUP BY r.sim_time) m
             GROUP BY t ORDER BY t'
        );
        $stmt->execute([$from, $to]);
        return array_map(
            static fn (array $row): array => ['t' => (string) $row['t'], 'kw' => round((float) $row['kw'], 2)],
            $stmt->fetchAll()
        );
    }

    /** The time on the real clock of every place but UIU, or null in live mode: then there is only one clock. */
    public function realTime(): ?string
    {
        return AppMode::isLive() ? null : $this->clocks->time(PlaceClock::real());
    }

    /** @return list<int> the viewer's rooms that follow the real clock */
    public function realClockZoneIds(): array
    {
        return array_map('intval', $this->pdo->query('SELECT z.id FROM zones z WHERE ' . $this->scope->sql('z.site_id') . ' AND ' . PlaceClock::real()->places('z.site_id'))->fetchAll(PDO::FETCH_COLUMN));
    }

    /** The day (Y-m-d) on clock(), or null if it has no row. */
    public function simDay(): ?string
    {
        $time = $this->simTime();
        return $time === null ? null : substr($time, 0, 10);
    }

    /** The time (Y-m-d H:i:s) on clock(), or null if it has no row. */
    public function simTime(): ?string
    {
        return $this->clocks->time($this->clock());
    }

    /**
     * kWh per zone between two times (from included, to excluded), one query for every zone.
     * kWh = SUM(watts) / 60000, the same rule as kwhOfDay(). Zones with no readings give 0.
     *
     * @return list<array{zone: string, kwh: float}>
     */
    public function kwhByZone(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.name AS zone, COALESCE(SUM(r.watts), 0) / 60000 AS kwh
             FROM zones z
             LEFT JOIN devices d ON d.zone_id = z.id
             LEFT JOIN (SELECT device_id, SUM(watts) AS watts FROM energy_readings
                        WHERE sim_time >= ? AND sim_time < ? GROUP BY device_id) r ON r.device_id = d.id
             WHERE ' . $this->scope->sql('z.site_id') . '
             GROUP BY z.id, z.name'
        );
        $stmt->execute([$from, $to]);
        return array_map(
            static fn (array $row): array => ['zone' => (string) $row['zone'], 'kwh' => (float) $row['kwh']],
            $stmt->fetchAll()
        );
    }

    /**
     * Occupied minutes per zone between two times (from included, to excluded), one query for
     * every zone. An occupancy_log row sets the state from its sim_time until the zone's next
     * row. Only the part inside [from, to) counts, so a row from before "from" still counts
     * from "from" on. Rows at or after "to" are ignored, so nothing after the current time counts.
     *
     * @return list<array{zone: string, minutes: int}>
     */
    public function occupiedMinutesByZone(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.name AS zone,
                    COALESCE(SUM(CASE WHEN seg.occupied = 1 AND seg.start_at < seg.end_at
                                      THEN TIMESTAMPDIFF(MINUTE, seg.start_at, seg.end_at) ELSE 0 END), 0) AS minutes
             FROM zones z
             LEFT JOIN (
                 SELECT o.zone_id, o.occupied,
                        GREATEST(o.sim_time, ?) AS start_at,
                        LEAST(COALESCE(LEAD(o.sim_time) OVER (PARTITION BY o.zone_id ORDER BY o.sim_time, o.id), ?), ?) AS end_at
                 FROM occupancy_log o
                 WHERE o.sim_time < ?
             ) seg ON seg.zone_id = z.id
             WHERE ' . $this->scope->sql('z.site_id') . '
             GROUP BY z.id, z.name'
        );
        $stmt->execute([$from, $to, $to, $to]);
        return array_map(
            static fn (array $row): array => ['zone' => (string) $row['zone'], 'minutes' => (int) $row['minutes']],
            $stmt->fetchAll()
        );
    }
}
