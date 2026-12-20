<?php
declare(strict_types=1);

namespace Tests\Integration;

/** SCRUM-121: migration 014 adds device_schedules and the SCHEDULE source, keeps all data, and is safe to run twice. */
final class Migration014Test extends DatabaseTestCase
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
        $pdo->exec('DROP TABLE IF EXISTS device_schedules');
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec("ALTER TABLE device_state_log MODIFY COLUMN source ENUM('MANUAL', 'RULE', 'SCENARIO') NOT NULL");
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source) VALUES (1, 'OFF', 'ON', 'MANUAL')");
        $before = $pdo->query('SELECT id, device_id, source FROM device_state_log ORDER BY id')->fetchAll();

        $file = dirname(__DIR__, 2) . '/database/migrations/014_device_schedules.sql';
        foreach ([1, 2] as $run) {
            self::runSqlFile($file);
            self::assertSame("enum('MANUAL','RULE','SCENARIO','SCHEDULE')", $this->columnType('device_state_log', 'source'), "run $run");
            self::assertSame("set('MON','TUE','WED','THU','FRI','SAT','SUN')", $this->columnType('device_schedules', 'days'), "run $run");
        }

        self::assertSame($before, $pdo->query('SELECT id, device_id, source FROM device_state_log ORDER BY id')->fetchAll(), 'no data lost');
        $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at) VALUES (1, 'MON,FRI', 'DUSK', 'DAWN')");
        try {
            $pdo->exec("INSERT INTO device_schedules (device_id, days, on_at, off_at) VALUES (1, 'SUN', '18:00', '23:00')");
            self::fail('a second schedule for one device was accepted');
        } catch (\PDOException $e) {
            self::assertSame('23000', $e->getCode(), 'one schedule per device');
        }
        $pdo->exec("INSERT INTO device_state_log (device_id, from_state, to_state, source) VALUES (1, 'ON', 'OFF', 'SCHEDULE')");
        $pdo->exec('DELETE FROM device_schedules');
        $pdo->exec('DELETE FROM device_state_log');
    }

    public function testKeepsAChangeSourceAnotherMigrationAdded(): void
    {
        // As if 015 (after-hours alerts, SCRUM-122) ran first.
        $pdo = $this->pdo();
        $pdo->exec('DELETE FROM device_state_log');
        $pdo->exec("ALTER TABLE device_state_log MODIFY COLUMN source ENUM('MANUAL', 'RULE', 'SCENARIO', 'AFTER_HOURS') NOT NULL");
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/014_device_schedules.sql');
        self::assertSame("enum('MANUAL','RULE','SCENARIO','AFTER_HOURS','SCHEDULE')", $this->columnType('device_state_log', 'source'));
        $pdo->exec("ALTER TABLE device_state_log MODIFY COLUMN source ENUM('MANUAL', 'RULE', 'SCENARIO', 'SCHEDULE') NOT NULL");
    }

    public function testSchemaSqlAndTheMigrationAgree(): void
    {
        // schema.sql made this database; the migration must build the same table.
        $fromSchema = $this->pdo()->query('SHOW CREATE TABLE device_schedules')->fetch()['Create Table'];
        $this->pdo()->exec('DROP TABLE device_schedules');
        self::runSqlFile(dirname(__DIR__, 2) . '/database/migrations/014_device_schedules.sql');
        $fromMigration = $this->pdo()->query('SHOW CREATE TABLE device_schedules')->fetch()['Create Table'];
        $strip = static fn (string $sql): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql);
        self::assertSame($strip($fromSchema), $strip($fromMigration), 'same table, apart from the id counter');
    }
}
