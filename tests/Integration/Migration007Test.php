<?php
declare(strict_types=1);

namespace Tests\Integration;

/** CR-001: migration 007 adds the sensor columns, the new enum values and two tables, and is safe to run twice. */
final class Migration007Test extends DatabaseTestCase
{
    private function columnType(string $table, string $column): ?string
    {
        $type = $this->pdo()->prepare(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $type->execute([$table, $column]);
        $v = $type->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function testUpgradesAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('DROP TABLE sensor_keys');
        $pdo->exec('DROP TABLE demo_snapshot');
        $pdo->exec('ALTER TABLE devices DROP COLUMN sensor_seen_at');
        $pdo->exec('ALTER TABLE zones DROP COLUMN sensor_seen_at');
        $pdo->exec("ALTER TABLE occupancy_log MODIFY source ENUM('SCENARIO', 'QR') NOT NULL");
        $pdo->exec("ALTER TABLE alerts MODIFY type ENUM('OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN', 'DEVICE_UNREACHABLE') NOT NULL");
        $devices = (int) $pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn();

        $file = dirname(__DIR__, 2) . '/database/migrations/007_sensors.sql';
        foreach ([1, 2] as $run) {
            self::runSqlFile($file);
            self::assertSame('datetime', $this->columnType('devices', 'sensor_seen_at'), "run $run");
            self::assertSame('datetime', $this->columnType('zones', 'sensor_seen_at'), "run $run");
            self::assertStringContainsString("'SENSOR'", (string) $this->columnType('occupancy_log', 'source'));
            self::assertStringContainsString("'SENSOR_SILENT'", (string) $this->columnType('alerts', 'type'));
            self::assertSame('char(64)', $this->columnType('sensor_keys', 'key_hash'));
            self::assertNotNull($this->columnType('demo_snapshot', 'state'));
        }
        self::assertSame($devices, (int) $pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn(), 'no data lost');
    }
}
