<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-93: migration 005 adds devices.driver and the DEVICE_UNREACHABLE alert type, and is safe to run twice. */
final class Migration005Test extends DatabaseTestCase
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

    public function testAddsTheColumnAndTheAlertTypeToAnOlderDatabaseAndRunsTwice(): void
    {
        $pdo = $this->pdo();
        $pdo->exec('ALTER TABLE devices DROP COLUMN driver');
        $pdo->exec("ALTER TABLE alerts MODIFY type ENUM('OVER_RATED', 'LONG_RUNTIME', 'EMPTY_ZONE', 'AFTER_HOURS', 'SAFETY_BLOCKED', 'API_DOWN') NOT NULL");
        self::assertNull($this->columnType('devices', 'driver'));

        $file = dirname(__DIR__, 2) . '/database/migrations/005_device_driver.sql';
        self::runSqlFile($file);
        self::assertSame("enum('mqtt')", $this->columnType('devices', 'driver'));
        self::assertStringContainsString("'DEVICE_UNREACHABLE'", (string) $this->columnType('alerts', 'type'));

        self::runSqlFile($file); // second run: no error, nothing changes
        self::assertSame("enum('mqtt')", $this->columnType('devices', 'driver'));
        self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM devices WHERE driver IS NOT NULL')->fetchColumn());
    }
}
