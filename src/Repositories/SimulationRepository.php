<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** SQL for the simulated clock (sim_state) and what a tick writes (FR-12, FR-13). */
class SimulationRepository
{
    private const INSERT_CHUNK = 500;
    /** The site the scenario files describe: the default one, UIU campus (SCRUM-110). */
    private const SITE = SiteRepository::DEFAULT_SITE_SQL;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function begin(): void
    {
        $this->pdo->beginTransaction();
    }

    public function commit(): void
    {
        $this->pdo->commit();
    }

    public function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    /**
     * The single sim_state row with its scenario, locked until commit so two browser
     * tabs ticking at once can't apply the same rows twice.
     *
     * @return array{scenario_id: ?int, scenario_name: ?string, csv_path: ?string, sim_time: string,
     *               speed: int, running: bool, last_tick_real: ?string}|null
     */
    public function lockState(): ?array
    {
        $row = $this->pdo->query(
            'SELECT s.scenario_id, c.name AS scenario_name, c.csv_path, s.sim_time, s.speed, s.running, s.last_tick_real
             FROM sim_state s LEFT JOIN scenarios c ON c.id = s.scenario_id
             WHERE s.id = 1 FOR UPDATE'
        )->fetch();
        if ($row === false) {
            return null;
        }
        return [
            'scenario_id' => $row['scenario_id'] === null ? null : (int) $row['scenario_id'],
            'scenario_name' => $row['scenario_name'],
            'csv_path' => $row['csv_path'],
            'sim_time' => (string) $row['sim_time'],
            'speed' => (int) $row['speed'],
            'running' => (int) $row['running'] === 1,
            'last_tick_real' => $row['last_tick_real'],
        ];
    }

    /**
     * The scenario file and simulated time, without locking (SCRUM-89, for ScenarioLevels).
     *
     * @return array{csv_path: ?string, sim_time: string, running: bool}|null
     */
    public function scenarioAndTime(): ?array
    {
        $row = $this->pdo->query(
            'SELECT c.csv_path, s.sim_time, s.running FROM sim_state s LEFT JOIN scenarios c ON c.id = s.scenario_id WHERE s.id = 1'
        )->fetch();
        return $row === false ? null : ['csv_path' => $row['csv_path'], 'sim_time' => (string) $row['sim_time'], 'running' => (int) $row['running'] === 1];
    }

    public function saveState(?int $scenarioId, string $simTime, int $speed, bool $running, ?string $lastTickReal): void
    {
        $this->pdo->prepare(
            'UPDATE sim_state SET scenario_id = ?, sim_time = ?, speed = ?, running = ?, last_tick_real = ? WHERE id = 1'
        )->execute([$scenarioId, $simTime, $speed, (int) $running, $lastTickReal]);
    }

    /**
     * The scenario registered for this file name, or null (SCRUM-83). The scenarios table is the
     * allowlist: a file name only counts if it is stored there exactly.
     *
     * @return array{id: int, name: string, file: string}|null
     */
    public function scenarioByFile(string $csvPath): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, csv_path FROM scenarios WHERE csv_path = ?');
        $stmt->execute([$csvPath]);
        $row = $stmt->fetch();
        // The column's collation ignores case and trailing spaces; the file name must match exactly.
        if ($row === false || $row['csv_path'] !== $csvPath) {
            return null;
        }
        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'file' => (string) $row['csv_path']];
    }

    /**
     * Every registered scenario, for the pickers (SCRUM-84).
     *
     * @return list<array{id: int, name: string, file: string}>
     */
    public function scenarios(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'file' => (string) $r['csv_path']],
            $this->pdo->query('SELECT id, name, csv_path FROM scenarios ORDER BY id')->fetchAll());
    }

    /**
     * How many of the default site's devices have one of these names, and how many it has in all (CALC-13).
     *
     * @param list<string> $names
     * @return array{devices: int, total: int}
     */
    public function devicesNamed(array $names): array
    {
        $total = (int) $this->pdo->query('SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id WHERE z.site_id = ' . self::SITE)->fetchColumn();
        if ($names === []) {
            return ['devices' => 0, 'total' => $total];
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM devices d JOIN zones z ON z.id = d.zone_id
             WHERE z.site_id = ' . self::SITE . ' AND d.name IN (' . implode(',', array_fill(0, count($names), '?')) . ')'
        );
        $stmt->execute($names);
        return ['devices' => (int) $stmt->fetchColumn(), 'total' => $total];
    }

    public function scenarioExists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM scenarios WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Devices of the default site with a real meter, and its zones whose sensor reported at or after $since (CR-001,
     * live mode): the scenario says nothing about them. A meter that went silent stays one, because the scenario's
     * watts would then count as measured (J3-2). Scenario rows name targets of that site only (SCRUM-110).
     *
     * @return array{devices: array<string, true>, zones: array<string, true>} names as keys
     */
    public function sensored(string $since): array
    {
        $queries = [
            'devices' => 'SELECT d.name FROM devices d JOIN zones z ON z.id = d.zone_id
                          WHERE d.sensor_seen_at IS NOT NULL AND z.site_id = ' . self::SITE,
            'zones' => 'SELECT name FROM zones WHERE sensor_seen_at >= ? AND site_id = ' . self::SITE,
        ];
        $out = ['devices' => [], 'zones' => []];
        foreach ($queries as $key => $sql) {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($key === 'zones' ? [$since] : []);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
                $out[$key][(string) $name] = true;
            }
        }
        return $out;
    }

    /**
     * True if a zone with that name exists in the default site and the row was written. Zone
     * names are unique per site (SCRUM-110), and the scenario files describe the default site.
     */
    /** SCRUM-123: a scenario's room temperature, CO2 or PM2.5 for a default-site zone. True if a row was written. */
    public function logClimate(string $zoneName, string $metric, float $value, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO climate_readings (zone_id, metric, value, source, sim_time)
             SELECT id, ?, ?, 'SCENARIO', ? FROM zones WHERE name = ? AND site_id = " . self::SITE
        );
        $stmt->execute([$metric, round($value, 1), $simTime, $zoneName]);
        return $stmt->rowCount() === 1;
    }

    public function logOccupancy(string $zoneName, bool $occupied, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO occupancy_log (zone_id, occupied, source, sim_time)
             SELECT id, ?, 'SCENARIO', ? FROM zones WHERE name = ? AND site_id = " . self::SITE
        );
        $stmt->execute([(int) $occupied, $simTime, $zoneName]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Records the reading only while the device is ON: a device the rules or a
     * person switched off draws nothing. Only devices of the default site (SCRUM-110).
     * True if a row was written.
     */
    public function logReadingIfOn(string $deviceName, float $watts, string $simTime): bool
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO energy_readings (device_id, watts, sim_time)
             SELECT d.id, ?, ? FROM devices d JOIN zones z ON z.id = d.zone_id
             WHERE d.name = ? AND d.state = 'ON' AND z.site_id = " . self::SITE
        );
        $stmt->execute([$watts, $simTime, $deviceName]);
        return $stmt->rowCount() === 1;
    }

    /**
     * One reading per ON device per simulated minute from $firstMinute to $lastMinute (minutes
     * of the day, inclusive), written with a single multi-row INSERT. A reading stamped HH:MM:00
     * stands for that whole minute, so a day's kWh is SUM(watts) / 60000 (SCRUM-37).
     *
     * Watts are the device's latest reading of the day at or before that minute (the scenario's
     * value), else its rated_watt. A device that already has a reading at that exact minute
     * (a scenario row written just before) is skipped, so one device never has two readings
     * for one minute. Returns the number of rows written.
     *
     * $live: a device with a real meter gets what the meter said, and no row at all for a minute in which it had been
     * silent for AppMode::SENSOR_SILENT_MINUTES: energy nobody measured is not made up (J3-2).
     *
     * The hours these minutes fall in are added up again for the reports (EnergyHoursRepository).
     *
     * Retention: at most devices x 1440 rows per simulated day, and reset or a replay of the same day
     * clears them (clearDay). In live mode bin/prune-readings.php removes old minutes; their hours stay.
     */
    public function logMinuteReadings(string $day, int $firstMinute, int $lastMinute, bool $live = false): int
    {
        if ($firstMinute > $lastMinute) {
            return 0;
        }
        $written = $this->writeMinuteReadings($day, $firstMinute, $lastMinute, $live);
        // Also when nothing was written here: the scenario's own rows of these minutes count too.
        (new EnergyHoursRepository($this->pdo))->rollUp("$day " . gmdate('H:i:s', $firstMinute * 60), "$day " . gmdate('H:i:s', $lastMinute * 60));
        return $written;
    }

    private function writeMinuteReadings(string $day, int $firstMinute, int $lastMinute, bool $live): int
    {
        $devices = $this->pdo->query("SELECT id, rated_watt FROM devices WHERE state = 'ON' ORDER BY id")->fetchAll();
        if ($devices === []) {
            return 0;
        }
        $windowStart = sprintf('%s %s', $day, gmdate('H:i:s', $firstMinute * 60));
        $windowEnd = sprintf('%s %s', $day, gmdate('H:i:s', $lastMinute * 60));

        $metered = $live ? (new MeterRepository($this->pdo))->perMinute($windowStart, $windowEnd) : [];

        $latest = [];
        $before = $this->pdo->prepare(
            "SELECT d.id AS device_id, (SELECT r.watts FROM energy_readings r
                 WHERE r.device_id = d.id AND r.sim_time >= ? AND r.sim_time < ?
                 ORDER BY r.sim_time DESC, r.id DESC LIMIT 1) AS watts
             FROM devices d WHERE d.state = 'ON' HAVING watts IS NOT NULL"
        );
        $before->execute(["$day 00:00:00", $windowStart]);
        foreach ($before->fetchAll() as $row) {
            $latest[(int) $row['device_id']] = (float) $row['watts'];
        }

        $inWindow = []; // device id => [second of day => watts]
        $stmt = $this->pdo->prepare(
            'SELECT device_id, watts, TIME_TO_SEC(TIME(sim_time)) AS second FROM energy_readings
             WHERE sim_time BETWEEN ? AND ? ORDER BY sim_time, id'
        );
        $stmt->execute([$windowStart, $windowEnd]);
        foreach ($stmt->fetchAll() as $row) {
            $inWindow[(int) $row['device_id']][(int) $row['second']] = (float) $row['watts'];
        }

        $rows = []; // flat [device_id, watts, sim_time] triples
        foreach ($devices as $device) {
            $id = (int) $device['id'];
            $watts = $latest[$id] ?? (float) $device['rated_watt'];
            $scenario = $inWindow[$id] ?? [];
            for ($minute = $firstMinute; $minute <= $lastMinute; $minute++) {
                $second = $minute * 60;
                foreach ($scenario as $from => $w) { // the latest scenario value at or before this minute
                    if ($from <= $second) {
                        $watts = $w;
                    }
                }
                if (isset($scenario[$second])) {
                    continue;
                }
                $at = $day . ' ' . gmdate('H:i:s', $second);
                if (isset($metered[$id])) {
                    if (isset($metered[$id][$at])) {
                        $rows[] = [$id, $metered[$id][$at], $at];
                    }
                    continue;
                }
                $rows[] = [$id, $watts, $at];
            }
        }
        if ($rows === []) {
            return 0;
        }

        // Multi-row INSERTs of at most INSERT_CHUNK rows; all chunks commit together or not at all.
        $ownTransaction = !$this->pdo->inTransaction();
        if ($ownTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $statements = []; // row count => prepared statement
            foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
                $n = count($chunk);
                $statements[$n] ??= $this->pdo->prepare(
                    'INSERT INTO energy_readings (device_id, watts, sim_time) VALUES '
                    . implode(', ', array_fill(0, $n, '(?, ?, ?)'))
                );
                $statements[$n]->execute(array_merge(...$chunk));
            }
            if ($ownTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->transactionOpen()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return count($rows);
    }

    /** Removes what an earlier replay of this simulated day wrote, so a reset starts clean. */
    public function clearDay(string $dayStart, string $dayEnd): void
    {
        $this->pdo->prepare('DELETE FROM energy_readings WHERE sim_time BETWEEN ? AND ?')->execute([$dayStart, $dayEnd]);
        (new EnergyHoursRepository($this->pdo))->clear($dayStart, $dayEnd);
        $this->pdo->prepare("DELETE FROM occupancy_log WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ?")
            ->execute([$dayStart, $dayEnd]);
        $this->pdo->prepare("DELETE FROM climate_readings WHERE source = 'SCENARIO' AND sim_time BETWEEN ? AND ?")
            ->execute([$dayStart, $dayEnd]);
    }

    /** On a reset by a person: a door code scanned in the earlier run would keep its room in use in the next one. */
    public function clearCheckIns(string $dayStart, string $dayEnd): void
    {
        $this->pdo->prepare("DELETE FROM occupancy_log WHERE source = 'QR' AND sim_time BETWEEN ? AND ?")->execute([$dayStart, $dayEnd]);
    }

    /**
     * Ends the manual overrides that reach past $at (audit M7): after a reset the clock is back at
     * 00:00, and an override set later in the earlier run would keep the rules, schedules and comfort
     * off the device for most of the replayed day.
     */
    public function clearOverridesAfter(string $at): void
    {
        $this->pdo->prepare('UPDATE devices SET override_until = NULL WHERE override_until > ?')->execute([$at]);
    }

    /**
     * The replay starts the schedules again at $at. Without this, every window that ended in the earlier replay counts
     * as handled, or as switched by someone later, so its switch-off is skipped and the devices stay on.
     * The log rows stay as history; they only lose their place in a day that is played again.
     */
    public function restartSchedules(string $at): void
    {
        $this->pdo->exec('UPDATE device_schedules SET handled_until = NULL');
        $this->pdo->prepare('UPDATE device_state_log SET sim_time = NULL WHERE sim_time >= ?')->execute([$at]);
    }

    /**
     * On a simulation reset: the replay raises the day's alerts again, so the ones an earlier replay left unread are
     * marked as read and stay in the list as history. Alerts about real equipment and services are left alone.
     */
    public function readAlertsFrom(string $at): void
    {
        $this->pdo->prepare(
            "UPDATE alerts SET is_read = 1 WHERE is_read = 0 AND sim_time >= ?
                AND type NOT IN ('API_DOWN', 'DEVICE_UNREACHABLE', 'SENSOR_SILENT')"
        )->execute([$at]);
    }

    /**
     * On a simulation reset (SCRUM-122): closes the unanswered AFTER_HOURS alerts as RESOLVED and ends
     * every Keep on that runs past $at, so the replay from $at starts with no alert left over.
     */
    public function endAfterHoursAlerts(string $at): void
    {
        $this->pdo->exec("UPDATE alerts SET action_status = 'RESOLVED' WHERE type = 'AFTER_HOURS' AND action_status = 'PENDING'");
        $this->pdo->prepare(
            "UPDATE alerts SET keep_until = ? WHERE type = 'AFTER_HOURS' AND action_status = 'KEPT_ON' AND keep_until > ?"
        )->execute([$at, $at]);
    }

    /**
     * Zone name => occupied for the default site's zones (the names the scenario uses), from the
     * latest log row at or before $simTime.
     *
     * @return array<string, bool>
     */
    public function occupancyAt(string $simTime): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT z.name,
                    (SELECT o.occupied FROM occupancy_log o
                     WHERE o.zone_id = z.id AND o.sim_time <= ?
                     ORDER BY o.sim_time DESC, o.id DESC LIMIT 1) AS occupied
             FROM zones z WHERE z.site_id = ' . self::SITE . ' ORDER BY z.id'
        );
        $stmt->execute([$simTime]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(string) $row['name']] = (int) ($row['occupied'] ?? 0) === 1;
        }
        return $out;
    }

    /** Read live: a transaction can end on its own (an implicit commit, a lost connection). */
    private function transactionOpen(): bool
    {
        return $this->pdo->inTransaction();
    }

    /** False when another tick is raising alerts; it is not waited for. Per database, because lock names are server-wide. */
    public function tryScanLock(): bool
    {
        return (int) $this->pdo->query("SELECT GET_LOCK(CONCAT('ecosync_alert_scan_', MD5(DATABASE())), 0)")->fetchColumn() === 1;
    }

    public function releaseScanLock(): void
    {
        $this->pdo->query("SELECT RELEASE_LOCK(CONCAT('ecosync_alert_scan_', MD5(DATABASE())))");
    }
}
