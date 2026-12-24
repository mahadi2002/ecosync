<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 037 on a database without its parts: matches schema.sql, keeps the rows, runs twice. */
final class Migration037Test extends DatabaseTestCase
{
    public function testMatchesSchemaSqlKeepsTheRowsAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $create = static fn (): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $pdo->query('SHOW CREATE TABLE meter_readings')->fetch()['Create Table']);
        $want = $create();
        $pdo->exec('DROP TABLE meter_readings');
        for ($run = 1; $run <= 2; $run++) {
            self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/037_meters_and_check_ins.sql');
            self::assertSame($want, $create(), "run $run");
            $pdo->exec("INSERT IGNORE INTO meter_readings (device_id, minute_at, watts) SELECT MIN(id), '2027-01-05 09:00:00', 40 FROM devices");
            self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM meter_readings')->fetchColumn());
        }
    }
}
