<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 033 on a database without the index: matches schema.sql, keeps the rows, runs twice. */
final class Migration033Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlKeepsTheRowsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $indexes = static fn (): array => $pdo->query("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_state_log'
            GROUP BY INDEX_NAME ORDER BY INDEX_NAME")->fetchAll(\PDO::FETCH_KEY_PAIR);
        $want = $indexes();
        self::assertSame('device_id,sim_time', $want['idx_state_log_device_sim'] ?? null);
        $pdo->exec('ALTER TABLE device_state_log DROP KEY idx_state_log_device_sim');
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source, sim_time)
            SELECT id, 'OFF', 'ON', 'MANUAL', '2026-12-21 10:00:00' FROM devices");
        $rows = $pdo->query('SELECT * FROM device_state_log ORDER BY id')->fetchAll();
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/033_state_log_sim_time.sql');
            self::assertSame($want, $indexes(), "run $run");
            self::assertSame($rows, $pdo->query('SELECT * FROM device_state_log ORDER BY id')->fetchAll());
        }
    }
}
