<?php
declare(strict_types=1);

namespace Tests\Integration;

/** Migration 042 adds more_times to device_schedules and site_hours, keeps all data, is safe to run twice and matches schema.sql. */
final class Migration042Test extends DatabaseTestCase
{
    private const FILE = '/database/migrations/042_more_times.sql';

    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return $this->pdo()->query(
            "SELECT TABLE_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, ORDINAL_POSITION FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'more_times' ORDER BY TABLE_NAME"
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function testUpgradesAnOlderDatabaseRunsTwiceAndAgreesWithTheSchema(): void
    {
        $pdo = $this->pdo();
        $fromSchema = $this->columns();
        self::assertCount(2, $fromSchema);
        $pdo->exec('DELETE FROM device_schedules');
        $device = (int) $pdo->query('SELECT MIN(id) FROM devices')->fetchColumn();
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at) VALUES ($device, 'MON', '15:00', '17:00')");
        $pdo->exec('ALTER TABLE device_schedules DROP COLUMN more_times');
        $pdo->exec('ALTER TABLE site_hours DROP COLUMN more_times');
        foreach ([1, 2] as $run) {
            self::runSqlFile(dirname(__DIR__, 2) . self::FILE);
            self::assertSame($fromSchema, $this->columns(), "run $run");
        }
        self::assertSame(['MON', '15:00', '17:00', ''], $pdo->query('SELECT days, on_at, off_at, more_times FROM device_schedules')->fetch(\PDO::FETCH_NUM), 'no data lost');
        $pdo->exec('DELETE FROM device_schedules');
    }
}
