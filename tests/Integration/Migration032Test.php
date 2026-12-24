<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 032 on a database without the hourly table: matches schema.sql, back-fills every reading, runs twice. */
final class Migration032Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlFillsTheHoursAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $create = static fn (): string => (string) $pdo->query('SHOW CREATE TABLE device_energy_hours')->fetch(\PDO::FETCH_NUM)[1];
        $want = $create();
        $pdo->exec('DROP TABLE device_energy_hours');
        $pdo->exec('DELETE FROM energy_readings');
        // every device, two hours on two days
        $pdo->exec("INSERT INTO energy_readings (device_id, watts, sim_time)
            SELECT d.id, d.id * 1.25, t.at FROM devices d
            JOIN (SELECT '2026-12-01 10:00:00' AS at UNION SELECT '2026-12-01 10:59:00' UNION SELECT '2026-12-01 11:00:00' UNION SELECT '2026-12-02 23:59:00') t");
        $sums = "SELECT device_id, DATE_FORMAT(sim_time, '%Y-%m-%d %H:00:00') AS h, SUM(watts) AS w FROM energy_readings GROUP BY device_id, h ORDER BY device_id, h";
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/032_energy_hours.sql');
            self::assertSame($want, $create(), "run $run");
            self::assertSame(
                $pdo->query($sums)->fetchAll(),
                $pdo->query('SELECT device_id, hour_start AS h, watt_minutes AS w FROM device_energy_hours ORDER BY device_id, hour_start')->fetchAll(),
                "run $run"
            );
        }
        // Hours whose minutes were cleaned away stay when an update imports it again.
        $kept = $pdo->query('SELECT SUM(watt_minutes) FROM device_energy_hours')->fetchColumn();
        $pdo->exec('DELETE FROM energy_readings');
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/032_energy_hours.sql');
        self::assertSame($kept, $pdo->query('SELECT SUM(watt_minutes) FROM device_energy_hours')->fetchColumn());
    }
}
